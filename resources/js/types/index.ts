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
    /** Only active on exactly this URL (an overview whose URL prefixes its siblings'). */
    exact?: boolean;
}

export interface SharedData {
    name: string;
    quote: { message: string; author: string };
    auth: Auth;
    flash: { success?: string | null };
    site: Site | null;
    sites: { id: number; slug: string; name: string }[];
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
    volume_threshold_orders?: number | null;
    volume_fee_pence?: number | null;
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

export interface Site {
    id: number;
    slug: string;
    name: string;
    status: Operator['status'];
    role: 'owner' | 'admin' | 'staff' | 'rafflelabs' | null;
    canPublish: boolean;
    url: string;
    plan: string | null;
    colour: string;
    counts: { winners: number; withdrawals: number };
    cashWallet: boolean;
}

export type CompetitionStatus = 'draft' | 'scheduled' | 'live' | 'sold_out' | 'paused' | 'closed' | 'drawn' | 'carried' | 'void' | 'cancelled';

export interface CompetitionRow {
    id: number;
    title: string;
    ref: string | null;
    status: CompetitionStatus;
    category: string | null;
    ticket_price_pence: number;
    max_tickets: number;
    sold: number;
    closes_at: string | null;
    image_url: string | null;
    is_featured: boolean;
    archived: boolean;
}

export interface WinnerRow {
    id: number;
    kind: 'end' | 'instant';
    position: number | null;
    ticket_number: number;
    prize_name: string;
    prize_value_pence: number;
    owner_ref: string;
    display_name: string | null;
    claim_status: 'unclaimed' | 'claimed' | 'paid' | 'forfeited';
    notes: string | null;
    won_at: string | null;
    competition?: { id: number; title: string } | null;
    customer?: { id: number; name: string; email: string } | null;
    public_name?: string;
    /** A free postal entrant without an account: the name and postcode from their envelope. */
    postal?: { name: string; postcode: string } | null;
}

export interface CompetitionDetail extends CompetitionRow {
    slug: string;
    subtitle: string | null;
    draw_mode: 'auto' | 'live';
    ticket_allocation: 'random' | 'sequential' | 'chosen';
    max_per_person: number | null;
    opens_at: string | null;
    published_at: string | null;
    cash_alternative_pence: number | null;
    commitment: string | null;
    beacon_round: number | null;
    drawn_at: string | null;
    site_url: string | null;
    verify_url: string | null;
    prizes: { id: number; kind: 'end' | 'instant'; name: string; value_pence: number; quantity: number }[];
    winners: WinnerRow[];
    cancellable: boolean;
    cancellation: {
        at: string;
        reason: string;
        method: 'original' | 'credit';
        report: {
            state: 'refunding' | 'done' | 'needs_attention';
            refunded_lines: number;
            to_card_pence: number;
            to_credit_pence: number;
            fell_back: number;
            problems: string[];
        } | null;
    } | null;
}
