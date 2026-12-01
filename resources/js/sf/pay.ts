/**
 * The payment page on the operator's own site (storefront/pay.blade.php). Card details are typed into fields or a
 * window hosted by the payment provider, so they never reach our server. When the provider says it's done, the
 * customer goes to checkout/return, where the payment is checked server to server before anything happens.
 */

type CashflowsLib = {
    initCard(number: string, name: string, expiry: string, cvc: string, button: string): Promise<void>;
    checkout(): Promise<unknown>;
};

type DnaWindow = {
    configure(options: Record<string, unknown>): void;
    openPaymentIframeWidget(data: Record<string, unknown>): void;
    closePaymentWidget(): void;
};

declare global {
    interface Window {
        DNAPayments?: DnaWindow;
    }
}

function show(root: HTMLElement, message: string): void {
    const box = root.querySelector<HTMLElement>('[data-pay-error]');
    if (box) {
        box.textContent = message;
        box.hidden = false;
    }
}

async function cashflows(root: HTMLElement, returnUrl: string): Promise<void> {
    const token = root.dataset.token ?? '';
    const integration = root.dataset.integration === '1';
    const button = root.querySelector<HTMLButtonElement>('#pay-with-card');
    try {
        const { Cashflows } = (await import('cashflows-clientlib-js/src/cashflows.js')) as unknown as {
            Cashflows: new (token: string, integration: boolean) => CashflowsLib;
        };
        const cf = new Cashflows(token, integration);
        await cf.initCard('#card-number', '#card-name', '#card-expiration', '#card-cvc', '#pay-with-card');
        root.querySelector('[data-pay-loading]')?.setAttribute('hidden', '');
        if (button) button.disabled = false;
        cf.checkout()
            .then(() => window.location.assign(returnUrl))
            .catch(() => window.location.assign(returnUrl)); // the return page says what happened, and why
    } catch {
        show(root, 'We couldn’t load the card form. Please refresh the page, or go back to your basket and try again.');
    }
}

function dna(root: HTMLElement, returnUrl: string): void {
    const payment = JSON.parse(root.querySelector('#dna-payment')?.textContent ?? '{}') as Record<string, unknown>;
    const open = root.querySelector<HTMLButtonElement>('[data-dna-open]');
    const script = document.createElement('script');
    script.src = root.dataset.script ?? '';
    script.onerror = () => show(root, 'We couldn’t load the payment window. Please refresh the page and try again.');
    script.onload = () => {
        const api = window.DNAPayments;
        if (!api) return;
        api.configure({
            isTestMode: root.dataset.test === '1',
            autoRedirectDelayInMs: 0,
            events: {
                paid: () => {
                    api.closePaymentWidget();
                    window.location.assign(returnUrl);
                },
                declined: () => {
                    api.closePaymentWidget();
                    window.location.assign(returnUrl);
                },
                cancelled: () => {
                    if (open) open.disabled = false;
                },
            },
        });
        root.querySelector('[data-pay-loading]')?.setAttribute('hidden', '');
        const start = () => {
            if (open) open.disabled = true;
            api.openPaymentIframeWidget(payment);
        };
        if (open) {
            open.disabled = false;
            open.addEventListener('click', start);
        }
        start();
    };
    document.head.appendChild(script);
}

export function payPage(): void {
    const root = document.querySelector<HTMLElement>('[data-pay]');
    if (!root) return;
    const returnUrl = root.dataset.return ?? '/basket';
    if (root.dataset.pay === 'cashflows') void cashflows(root, returnUrl);
    if (root.dataset.pay === 'dna') dna(root, returnUrl);
}
