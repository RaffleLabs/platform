<?php

namespace App\Pricing;

/**
 * What RaffleLabs sells from December 2026. Our main offer stays the build packages from the live site (Starter,
 * Growth and Bespoke: a one-off setup, then hosting, no per-order fee). Alongside them, a pay-monthly option: one
 * plan for every site (£80 a month plus 10p per paid order) with a one-off setup choice. Used by the pricing
 * migrations and the catalogue seeder; super-admin can change any price.
 */
final class DefaultCatalog
{
    public const PLAN = [
        'key' => 'platform', 'name' => 'RaffleLabs Platform', 'sort_order' => 1,
        'description' => 'Everything included, on every site.',
        'monthly_price_pence' => 8000, 'per_order_fee_pence' => 10, 'is_active' => true,
        'features' => ['Website builder and hosting', 'Unlimited competitions', 'Instant wins and games', 'Live and auto draws with Verity', 'Site credit, VIP levels and daily spin', 'Card payments with Cashflows or DNA Payments', 'Credit card rules from the DCMS code built in', 'Your own domain, team and reports'],
    ];

    /** Build packages (kind "build"), worded as on the live rafflelabs.co.uk. */
    public const BUILD_PACKAGES = [
        ['key' => 'starter', 'kind' => 'build', 'name' => 'Starter', 'sort_order' => 1, 'setup_price_pence' => 199500, 'hosting_monthly_pence' => 9900, 'per_order_fee_pence' => 0,
            'description' => 'A reliable, fully supported raffle platform built on a proven template, ready to launch fast.',
            'includes' => ['Template design & build', 'Live draw winner reveal', 'Auto draws', 'Discount codes', 'Responsible-play controls', 'Admin dashboard', 'Basic reporting', 'Payment gateway setup & integration', 'Facebook (Meta) RMG licence application']],
        ['key' => 'growth', 'kind' => 'build', 'name' => 'Growth', 'sort_order' => 2, 'setup_price_pence' => 249500, 'was_price_pence' => 299900, 'hosting_monthly_pence' => 9900, 'per_order_fee_pence' => 0,
            'description' => 'For competition sites ready to drive repeat play, with instant wins and player wallets built in from day one.',
            'includes' => ['Instant wins', 'Site credit & player wallets', 'Template design & build', 'Live draw winner reveal', 'Auto draws', 'Discount codes', 'Responsible-play controls', 'Admin dashboard', 'Basic reporting', 'Payment gateway setup & integration', 'Facebook (Meta) RMG licence application']],
        ['key' => 'bespoke', 'kind' => 'build', 'name' => 'Bespoke', 'sort_order' => 3, 'setup_price_pence' => null, 'hosting_monthly_pence' => 9900, 'per_order_fee_pence' => 0,
            'description' => 'For competition businesses that want full freedom over design and layout, specialised features and tighter ongoing support.',
            'includes' => ['Fully bespoke design & custom layouts', 'Specialised feature development', 'Custom game types', 'Advanced reporting & analytics', 'Priority onboarding & dedicated support', 'Hands-on marketing & compliance guidance']],
    ];

    /** The pay-monthly option's one-off setup choices (kind "platform"). */
    public const PACKAGES = [
        ['key' => 'diy', 'kind' => 'platform', 'name' => 'Do it yourself', 'sort_order' => 11, 'setup_price_pence' => 0,
            'description' => 'Build your site yourself in our builder.',
            'includes' => ['Every platform feature', 'Ready-made template to start from', 'Step-by-step setup guide', 'Help by email']],
        ['key' => 'we_build', 'kind' => 'platform', 'name' => 'We build it', 'sort_order' => 12, 'setup_price_pence' => 175000,
            'description' => 'We set up the template for you, ready to launch.',
            'includes' => ['Everything in Do it yourself', 'Your branding, colours and pages set up', 'Your first competitions loaded', 'Payments and domain connected', 'Meta RMG licence application']],
        ['key' => 'bespoke_design', 'kind' => 'platform', 'name' => 'Bespoke design', 'sort_order' => 13, 'setup_price_pence' => 399900,
            'description' => 'A design made for your brand, beyond the standard template.',
            'includes' => ['Everything in We build it', 'Custom design and layouts', 'Same platform features and updates', 'Priority onboarding']],
        ['key' => 'bespoke_build', 'kind' => 'platform', 'name' => 'Bespoke features', 'sort_order' => 14, 'setup_price_pence' => null,
            'description' => 'New features built to your brief.',
            'includes' => ['Everything in Bespoke design', 'Custom functionality', 'Quoted from your brief']],
    ];

    /** META RMG licensing, done for you. */
    public const RMG_LICENSING_PENCE = 100000;
}
