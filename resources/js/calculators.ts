/**
 * The free tools at /tools/: the same sums as App\Marketing\Calculators (PHP renders the first result), re-run
 * in the browser as people type. Money is integer pence.
 */
import { formatPence } from './lib/money';

const pence = (v: string) => Math.max(0, Math.round((parseFloat(v) || 0) * 100));
const whole = (v: string, min = 0) => Math.max(min, Math.floor(parseFloat(v) || 0));
const gbp = (p: number) => (p < 0 ? '−' : '') + formatPence(Math.abs(p), '£0');

export function ticket(
    prize: number,
    price: number,
    tickets: number,
    perOrder: number,
    cardPercent: number,
    ticketsPerOrder: number,
    marketing: number,
) {
    const tpo = Math.max(1, ticketsPerOrder);
    const profitAt = (sold: number) => {
        const income = sold * price;
        return Math.round(income - (income * cardPercent) / 100 - Math.ceil(sold / tpo) * perOrder - prize - marketing);
    };
    const margin = price * (1 - cardPercent / 100) - perOrder / tpo;
    let breakEven: number | null = margin > 0 ? Math.ceil((prize + marketing) / margin) : null;
    if (breakEven !== null) {
        while (breakEven > 0 && profitAt(breakEven - 1) >= 0) breakEven--;
        while (profitAt(breakEven) < 0) breakEven++;
        if (breakEven > tickets) breakEven = null;
    }
    return {
        income: tickets * price,
        profit: profitAt(tickets),
        costs: tickets * price - profitAt(tickets),
        breakEven,
        at50: profitAt(Math.floor(tickets * 0.5)),
        at75: profitAt(Math.floor(tickets * 0.75)),
    };
}

function atLeastOne(pool: number, drawn: number, mine: number): number {
    if (drawn <= 0 || mine <= 0) return 0;
    let none = 1;
    for (let i = 0; i < mine; i++) {
        none *= (pool - drawn - i) / (pool - i);
        if (none <= 0) return 1;
    }
    return 1 - none;
}

export function odds(tickets: number, sold: number, mine: number, mainPrizes: number, instantPrizes: number) {
    const s = Math.max(1, Math.min(sold, tickets));
    const m = Math.max(0, Math.min(mine, s));
    return { main: atLeastOne(s, Math.min(mainPrizes, s), m), instant: atLeastOne(tickets, Math.min(instantPrizes, tickets), m) };
}

export const oneIn = (c: number) =>
    c <= 0 ? 'No chance' : c >= 1 ? 'Certain' : '1 in ' + (1 / c).toLocaleString('en-GB', { maximumFractionDigits: 1 / c >= 100 ? 0 : 1 });
export const pct = (c: number) => (c <= 0 ? '0%' : c < 0.001 ? '<0.1%' : parseFloat((c * 100).toFixed(c < 0.1 ? 2 : 1)).toString() + '%');

function bind(form: HTMLFormElement, run: (v: (name: string) => string) => Record<string, string>) {
    const update = () => {
        const out = run((name) => (form.elements.namedItem(name) as HTMLInputElement | null)?.value ?? '');
        for (const [key, text] of Object.entries(out)) {
            const el = form.querySelector<HTMLElement>(`[data-out="${key}"]`);
            if (el) el.textContent = text;
        }
    };
    form.addEventListener('input', update);
    update();
}

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll<HTMLFormElement>('form[data-calc="ticket"]').forEach((form) =>
        bind(form, (v) => {
            const tickets = whole(v('tickets'), 1);
            const r = ticket(
                pence(v('prize')),
                pence(v('price')),
                tickets,
                pence(v('fee')),
                Math.min(100, parseFloat(v('card')) || 0),
                whole(v('tpo'), 1),
                pence(v('marketing')),
            );
            return {
                profit: gbp(r.profit),
                income: gbp(r.income),
                costs: gbp(r.costs),
                break_even:
                    r.breakEven === null
                        ? 'Not reached even at sell-out'
                        : `${r.breakEven.toLocaleString('en-GB')} tickets (${Math.round((r.breakEven / tickets) * 100)}%)`,
                at75: gbp(r.at75),
                at50: gbp(r.at50),
            };
        }),
    );
    document.querySelectorAll<HTMLFormElement>('form[data-calc="odds"]').forEach((form) =>
        bind(form, (v) => {
            const r = odds(whole(v('tickets'), 1), whole(v('sold'), 1), whole(v('mine')), whole(v('main')), whole(v('instant')));
            return { main: oneIn(r.main), main_pct: pct(r.main), instant: `${oneIn(r.instant)} (${pct(r.instant)})` };
        }),
    );
});
