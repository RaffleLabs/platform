import { LucideIcon } from 'lucide-react';

export interface Auth {
    user: User;
    isPlatformAdmin: boolean;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavGroup {
    title: string;
    items: NavItem[];
}

export interface NavItem {
    title: string;
    url: string;
    icon?: LucideIcon | null;
    isActive?: boolean;
}

export interface SharedData {
    name: string;
    quote: { message: string; author: string };
    auth: Auth;
    flash: { success?: string | null };
    [key: string]: unknown;
}

export interface User {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown; // This allows for additional properties...
}

export interface Plan {
    id: number;
    key: string;
    name: string;
    description: string | null;
    monthly_price_pence: number | null;
    per_order_fee_pence: number | null;
    features: string[] | null;
    is_active: boolean;
}

export interface Package {
    id: number;
    key: string;
    name: string;
    description: string | null;
    setup_price_pence: number | null;
    was_price_pence: number | null;
    hosting_monthly_pence: number | null;
    per_order_fee_pence: number;
    includes: string[] | null;
    is_active: boolean;
}

export interface Addon {
    id: number;
    key: string;
    name: string;
    description: string | null;
    price_pence: number | null;
    billing: 'one_off' | 'monthly';
    price_is_from: boolean;
    is_active: boolean;
}

export interface Operator {
    id: number;
    name: string;
    slug: string;
    status: 'onboarding' | 'live' | 'paused' | 'suspended';
    billing_model?: 'monthly' | 'done_for_you';
    plan?: { id: number; name: string } | null;
    package?: { id: number; name: string } | null;
    users_count?: number;
    created_at?: string;
}
