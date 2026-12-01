<?php

namespace Tests\Feature;

use App\Demos\DemoCalendar;
use App\Mail\DemoBooked;
use App\Mail\DemoCancelled;
use App\Models\DemoBooking;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** rafflelabs.co.uk/book-a-demo/: availability, the three steps, the booking, cancelling, and the admin. */
class DemoBookingTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = 'http://rafflelabs.test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CatalogSeeder::class);
        Carbon::setTestNow(Carbon::parse('2026-12-07 08:00', 'Europe/London')); // a Monday, GMT
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function cal(): DemoCalendar
    {
        return app(DemoCalendar::class);
    }

    /** @return list<string> UK times */
    private function times(string $date): array
    {
        return array_map(fn ($s) => $s->copy()->setTimezone('Europe/London')->format('H:i'), $this->cal()->slotsOn($date));
    }

    private function details(array $override = []): array
    {
        return array_replace([
            'date' => '2026-12-08', 'time' => '10:00', 'first_name' => 'Sam', 'last_name' => 'Jones', 'email' => 'sam@example.com',
            'phone' => '07000 000000', 'company' => 'Sam Comps',
            'answers' => ['stage' => 'Moving from another platform', 'platform' => 'RaffleX', 'cover' => 'Instant wins'],
        ], $override);
    }

    public function test_slots_follow_weekly_hours_notice_and_days_off(): void
    {
        $this->assertSame([], $this->times('2026-12-07'), 'today is inside the 12-hour notice');
        $tuesday = $this->times('2026-12-08');
        $this->assertSame('09:00', $tuesday[0]);
        $this->assertSame('16:30', end($tuesday), 'the last 30 minutes end at 17:00');
        $this->assertCount(16, $tuesday);
        $this->assertSame([], $this->times('2026-12-12'), 'Saturdays are off by default');
        $this->assertSame([], $this->times('2027-02-01'), 'beyond 30 days ahead');
        $this->assertSame([], $this->times('2026-12-01'), 'in the past');
        $this->assertSame([], $this->times('not-a-date'));

        $this->cal()->save(['blocked' => ['2026-12-08']] + $this->cal()->settings());
        $this->assertSame([], $this->times('2026-12-08'));
    }

    public function test_bookings_and_the_gap_between_demos_take_times_away(): void
    {
        $this->cal()->book(Carbon::parse('2026-12-08 10:00', 'Europe/London')->utc(), ['first_name' => 'A', 'email' => 'a@example.com', 'answers' => []]);
        $this->assertNotContains('10:00', $this->times('2026-12-08'));
        $this->assertContains('09:30', $this->times('2026-12-08'));

        $this->cal()->save(['buffer' => 15] + $this->cal()->settings());
        $this->assertNotContains('09:30', $this->times('2026-12-08'), '09:30–10:00 plus a 15-minute gap clashes');
        $this->assertNotContains('10:30', $this->times('2026-12-08'));
        $this->assertContains('11:00', $this->times('2026-12-08'));

        $this->cal()->save(['buffer' => 0, 'max_per_day' => 1] + $this->cal()->settings());
        $this->assertSame([], $this->times('2026-12-08'), 'a full day');
    }

    public function test_times_are_uk_time_across_the_clocks_changing(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-06-14 08:00', 'Europe/London')); // BST
        $slot = $this->cal()->slotsOn('2027-06-15')[0];
        $this->assertSame('2027-06-15 08:00', $slot->format('Y-m-d H:i'), '9:00 BST is 08:00 UTC');
    }

    public function test_the_three_steps_render_as_plain_pages(): void
    {
        $calendar = $this->browse('/book-a-demo/')->assertOk()->getContent();
        $this->assertStringContainsString('December 2026', $calendar);
        $this->assertStringContainsString('href="/book-a-demo/?date=2026-12-08#book"', $calendar);
        $this->assertStringContainsString('aria-label="Tuesday 8 December, 16 times available"', $calendar);
        $this->assertStringNotContainsString('?date=2026-12-12', $calendar, 'no link for a Saturday');
        $this->assertStringContainsString('href="/book-a-demo/?month=2027-01#book"', $calendar);

        $times = $this->browse('/book-a-demo/?date=2026-12-08')->getContent();
        $this->assertStringContainsString('Tuesday 8 December', $times);
        $this->assertStringContainsString('href="/book-a-demo/?date=2026-12-08&amp;time=09%3A00#book"', $times);
        $this->assertStringContainsString('>4:30pm</a>', $times);

        $details = $this->browse('/book-a-demo/?date=2026-12-08&time=10:00')->getContent();
        $this->assertStringContainsString('Your details', $details);
        $this->assertStringContainsString('name="time" value="10:00"', $details);
        $this->assertStringContainsString('Where are you at?', $details);
        $this->assertStringContainsString('10:00am to 10:30am (UK time)', $details);

        // A time that isn't free goes back to the calendar; nonsense is ignored.
        $this->assertStringNotContainsString('Your details', $this->browse('/book-a-demo/?date=2026-12-12&time=10:00')->getContent());
        $this->browse('/book-a-demo/?month=1999-01&date=bad')->assertOk();
    }

    public function test_booking_a_time_emails_both_sides_and_shows_the_booking(): void
    {
        Mail::fake();
        $response = $this->post(self::BASE.'/book-a-demo/', $this->details());

        $booking = DemoBooking::sole();
        $response->assertRedirect('/book-a-demo/booked/'.$booking->token.'/');
        $this->assertSame('2026-12-08 10:00', $booking->starts_at->format('Y-m-d H:i'));
        $this->assertSame('2026-12-08 10:30', $booking->ends_at->format('Y-m-d H:i'));
        $this->assertSame([['Where are you at?', 'Moving from another platform'], ['Which platform are you on now?', 'RaffleX']], array_slice($booking->answers, 0, 2));
        Mail::assertSent(DemoBooked::class, fn (DemoBooked $m) => $m->hasTo('sam@example.com') && ! $m->forTeam);
        Mail::assertSent(DemoBooked::class, fn (DemoBooked $m) => $m->hasTo(config('platform.enquiries_to')) && $m->forTeam);

        $page = $this->browse('/book-a-demo/booked/'.$booking->token.'/')->assertOk()->getContent();
        $this->assertStringContainsString('You’re booked in, Sam', $page);
        $this->assertStringContainsString('Tuesday 8 December 2026, 10:00am to 10:30am', $page);
        $this->assertStringContainsString('noindex', $page);

        $ics = $this->browse('/book-a-demo/booked/'.$booking->token.'/invite.ics');
        $ics->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8');
        $this->assertStringContainsString('DTSTART:20261208T100000Z', $ics->getContent());
        $this->assertStringContainsString('STATUS:CONFIRMED', $ics->getContent());

        $mail = (new DemoBooked($booking))->render();
        $this->assertStringContainsString('Tuesday 8 December 2026', $mail);
        $this->assertStringContainsString('Manage your booking', $mail);
    }

    public function test_a_time_can_only_be_booked_once(): void
    {
        Mail::fake();
        $this->post(self::BASE.'/book-a-demo/', $this->details());
        $this->post(self::BASE.'/book-a-demo/', $this->details(['email' => 'other@example.com']))
            ->assertRedirect('/book-a-demo/?date=2026-12-08#book')
            ->assertSessionHasErrors('time');
        $this->assertSame(1, DemoBooking::count());

        $this->post(self::BASE.'/book-a-demo/', $this->details(['date' => '2026-12-12']))->assertSessionHasErrors('time');
    }

    public function test_required_questions_and_the_honeypot(): void
    {
        $this->post(self::BASE.'/book-a-demo/', $this->details(['answers' => ['stage' => '']]))->assertSessionHasErrors('answers.stage');
        $this->post(self::BASE.'/book-a-demo/', $this->details(['answers' => ['stage' => 'Not a choice']]))->assertSessionHasErrors('answers.stage');
        $this->post(self::BASE.'/book-a-demo/', $this->details(['email' => 'nope']))->assertSessionHasErrors('email');
        $this->post(self::BASE.'/book-a-demo/', $this->details(['nickname' => 'bot']))->assertRedirect('/book-a-demo/');
        $this->assertSame(0, DemoBooking::count());
    }

    public function test_cancelling_frees_the_time_and_tells_the_team(): void
    {
        Mail::fake();
        $this->post(self::BASE.'/book-a-demo/', $this->details());
        $booking = DemoBooking::sole();

        $this->post(self::BASE.'/book-a-demo/booked/'.$booking->token.'/cancel')->assertRedirect('/book-a-demo/booked/'.$booking->token.'/');
        $this->assertTrue($booking->fresh()->isCancelled());
        $this->assertSame('customer', $booking->fresh()->cancelled_by);
        $this->assertContains('10:00', $this->times('2026-12-08'));
        Mail::assertSent(DemoCancelled::class, fn (DemoCancelled $m) => $m->forTeam);
        $this->assertStringContainsString('STATUS:CANCELLED', $this->browse('/book-a-demo/booked/'.$booking->token.'/invite.ics')->getContent());

        // The same time can be booked again.
        $this->post(self::BASE.'/book-a-demo/', $this->details(['email' => 'new@example.com']))->assertSessionHasNoErrors();
        $this->browse('/book-a-demo/booked/'.str_repeat('a', 48).'/')->assertNotFound();
    }

    public function test_when_booking_is_off_the_page_falls_back_to_the_enquiry_form(): void
    {
        $this->cal()->save(['enabled' => false] + $this->cal()->settings());
        $html = $this->browse('/book-a-demo/')->getContent();
        $this->assertStringContainsString('Request a demo', $html);
        $this->assertStringContainsString('name="type" value="demo"', $html);
    }

    public function test_only_platform_admins_see_the_admin(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('http://localhost/admin/demos')->assertForbidden();

        $user->forceFill(['platform_role' => 'owner'])->save();
        $this->actingAs($user)->get('http://localhost/admin/demos')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('admin/demos')->where('settings.duration', 30)->where('counts.upcoming', 0));
    }

    public function test_admin_settings_are_validated_and_change_the_times(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['platform_role' => 'owner'])->save();
        $settings = $this->cal()->settings();
        $url = 'http://localhost/admin/demos/settings';

        $bad = $settings;
        $bad['hours']['mon'] = [['17:00', '09:00']];
        $bad['questions'][] = ['id' => null, 'label' => 'Pick', 'type' => 'select', 'required' => false, 'options' => ['Only one']];
        $this->actingAs($admin)->put($url, $bad)->assertSessionHasErrors(['hours.mon.0', 'questions.5.options']);

        $good = array_replace($settings, ['duration' => 60, 'increment' => 60, 'hours' => array_replace($settings['hours'], ['tue' => [['13:00', '15:00']], 'sat' => [['10:00', '12:00']]])]);
        $good['questions'][] = ['id' => null, 'label' => 'How did you hear about us?', 'type' => 'text', 'required' => false, 'options' => []];
        $this->actingAs($admin)->put($url, $good)->assertSessionHasNoErrors();

        $this->assertSame(['13:00', '14:00'], $this->times('2026-12-08'));
        $this->assertSame(['10:00', '11:00'], $this->times('2026-12-12'));
        $this->assertSame('how_did_you_hear_about_us', $this->cal()->settings()['questions'][5]['id']);
    }

    public function test_admin_can_cancel_a_booking_and_the_customer_is_told(): void
    {
        Mail::fake();
        $admin = User::factory()->create();
        $admin->forceFill(['platform_role' => 'owner'])->save();
        $this->post(self::BASE.'/book-a-demo/', $this->details());
        $booking = DemoBooking::sole();

        $this->actingAs($admin)->put('http://localhost/admin/demos/'.$booking->id, ['notes' => 'Runs 3 sites'])->assertSessionHasNoErrors();
        $this->assertSame('Runs 3 sites', $booking->fresh()->notes);

        $this->actingAs($admin)->put('http://localhost/admin/demos/'.$booking->id, ['cancel' => true])->assertSessionHasNoErrors();
        $this->assertSame('admin', $booking->fresh()->cancelled_by);
        Mail::assertSent(DemoCancelled::class, fn (DemoCancelled $m) => $m->hasTo('sam@example.com') && ! $m->forTeam);
    }

    private function browse(string $path): TestResponse
    {
        return TestResponse::fromBaseResponse($this->app->make(Kernel::class)->handle(Request::create(self::BASE.$path)));
    }
}
