<?php

namespace App\Pricing;

/**
 * What RaffleLabs sells from December 2026: one plan for every site (£80 a month plus 10p per paid order), and a
 * one-off setup choice. Used by the pricing migration and the catalogue seeder; super-admin can change any price.
 */
final class DefaultCatalog
{
    public const PLAN = [
        'key' => 'platform', 'name' => 'RaffleLabs Platform', 'sort_order' => 1,
        'description' => 'Everything included, on every site.',
        'monthly_price_pence' => 8000, 'per_order_fee_pence' => 10, 'is_active' => true,
        'features' => ['Website builder and hosting', 'Unlimited competitions', 'Instant wins and games', 'Live and auto draws with Verity', 'Site credit, VIP levels and daily spin', 'Card payments with Cashflows or DNA Payments', 'Credit card rules from the DCMS code built in', 'Your own domain, team and reports'],
    ];

    public const PACKAGES = [
        ['key' => 'diy', 'name' => 'Do it yourself', 'sort_order' => 1, 'setup_price_pence' => 0,
            'description' => 'Build your site yourself in our builder.',
            'includes' => ['Every platform feature', 'Ready-made template to start from', 'Step-by-step setup guide', 'Help by email']],
        ['key' => 'we_build', 'name' => 'We build it', 'sort_order' => 2, 'setup_price_pence' => 175000,
            'description' => 'We set up the template for you, ready to launch.',
            'includes' => ['Everything in Do it yourself', 'Your branding, colours and pages set up', 'Your first competitions loaded', 'Payments and domain connected', 'Meta RMG licence application']],
        ['key' => 'bespoke_design', 'name' => 'Bespoke design', 'sort_order' => 3, 'setup_price_pence' => 399900,
            'description' => 'A design made for your brand, beyond the standard template.',
            'includes' => ['Everything in We build it', 'Custom design and layouts', 'Same platform features and updates', 'Priority onboarding']],
        ['key' => 'bespoke_build', 'name' => 'Bespoke features', 'sort_order' => 4, 'setup_price_pence' => null,
            'description' => 'New features built to your brief.',
            'includes' => ['Everything in Bespoke design', 'Custom functionality', 'Quoted from your brief']],
    ];
}
