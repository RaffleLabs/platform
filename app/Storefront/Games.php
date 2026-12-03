<?php

namespace App\Storefront;

/**
 * The instant-win games from packages/iw-games that an operator can choose, with their styles ("skins").
 * Mirrors the package's GAMES registry (packages/iw-games/src/registry.ts); GamesCatalogueTest checks they
 * match, so a game added to the package must be added here too. 'tiles' is the simple built-in reveal
 * (resources/js/sf/reveal.ts), kept for operators who want no game at all.
 */
final class Games
{
    public const SIMPLE = 'tiles';

    /** id => [name, one-line description, [skin id => skin name]] */
    public const ALL = [
        'scratch' => ['Scratch Card', 'Scratch the foil. Three matching symbols win.', ['silver' => 'Silver Foil', 'gold' => 'Golden Ticket']],
        'wheel' => ['Spin the Wheel', 'One spin per ticket.', ['carnival' => 'Carnival Lights', 'sunburst' => 'Sunburst']],
        'gems' => ['Gems', 'Smash six tiles. Three matching gems win.', ['cave' => 'Crystal Cave', 'reef' => 'Sunken Treasure']],
        'slots' => ['Slots', 'Spin for a full line.', ['fruit' => 'Classic Fruit', 'treasure' => 'Treasure Cove', 'neon' => 'Neon Arcade']],
        'plinko' => ['Plinko', 'Drop the ball and watch it bounce.', ['arcade' => 'Arcade Drop', 'sweet' => 'Sweet Drop']],
        'bingo' => ['Bingo', 'Numbers are called until a line lands, or doesn’t.', ['hall' => 'Classic Hall', 'neon' => 'Neon Night']],
        'pinata' => ['Piñata', 'Tap until it bursts.', ['fiesta' => 'Fiesta Star', 'rainbow' => 'Rainbow Burst']],
        'whack' => ['Whack-a-Mole', 'Bonk the moles. The last one holds the result.', ['garden' => 'Garden Moles', 'moon' => 'Moon Critters']],
        'claw' => ['Claw Machine', 'Line up the claw and grab a capsule.', ['arcade' => 'Arcade', 'candy' => 'Candy Shop']],
        'duck' => ['Hook a Duck', 'Hook a duck to see what’s underneath.', ['fairground' => 'Fairground', 'rainbow' => 'Rainbow Ducks']],
        'balloon' => ['Balloon Pop', 'Pop balloons to find the prize.', ['party' => 'Party', 'brand' => 'Brand Colours']],
    ];

    /** @return list<string> every reveal an operator can pick: the simple tiles and each game */
    public static function revealOptions(): array
    {
        return [self::SIMPLE, ...array_keys(self::ALL)];
    }

    public static function isGame(?string $id): bool
    {
        return $id !== null && isset(self::ALL[$id]);
    }

    /** A skin id that belongs to the game, or null (the game's first style). */
    public static function skin(string $game, mixed $skin): ?string
    {
        return is_string($skin) && isset(self::ALL[$game][2][$skin]) ? $skin : null;
    }

    /** For the dashboard's pickers. @return list<array{id: string, name: string, description: string, skins: list<array{id: string, name: string}>}> */
    public static function forPicker(): array
    {
        return array_map(fn ($id) => [
            'id' => $id, 'name' => self::ALL[$id][0], 'description' => self::ALL[$id][1],
            'skins' => array_map(fn ($sid) => ['id' => $sid, 'name' => self::ALL[$id][2][$sid]], array_keys(self::ALL[$id][2])),
        ], array_keys(self::ALL));
    }
}
