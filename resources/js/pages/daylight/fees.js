/*
 * What a ticketing platform takes from one event: App\Services\Marketing\TicketFees::costOf() line
 * for line, in the same order of operations, so a keystroke lands on the figure the server printed.
 * The rates are never written here; a page hands them over in `data-rates`.
 */
export function cost(rate, stripe, tickets, price) {
    if (!(tickets > 0) || !(price > 0)) {
        return 0;
    }
    if (rate.plans && rate.plans.length) {
        return cost(cheapest(rate, stripe, tickets, price), stripe, tickets, price);
    }

    const revenue = tickets * price;
    let perTicket = rate.low_price !== undefined && price <= rate.low_price
        ? (rate.low_fixed || 0)
        : price * (rate.percent || 0) + (rate.fixed || 0);
    if (rate.cap !== undefined) {
        perTicket = Math.min(perTicket, rate.cap);
    }
    let total = tickets * perTicket + revenue * (rate.processing || 0) + (rate.monthly || 0);
    if (rate.stripe !== false) {
        total += revenue * stripe.percent + tickets * stripe.fixed;
    }

    return total;
}

/** A platform with several plans, at the one that costs this event the least. */
export function cheapest(rate, stripe, tickets, price) {
    if (!rate.plans || !rate.plans.length) {
        return rate;
    }
    const { plans, ...base } = rate;

    return plans.map((plan) => ({ ...base, ...plan }))
        .reduce((best, plan) => (cost(plan, stripe, tickets, price) < cost(best, stripe, tickets, price) ? plan : best));
}

/** The same cost in the three parts a visitor sees: its fee on tickets, its plan, card processing. */
export function parts(rate, stripe, tickets, price) {
    const plan = cheapest(rate, stripe, tickets, price);
    const own = { ...plan, processing: 0, stripe: false };
    const total = cost(plan, stripe, tickets, price);
    const take = cost(own, stripe, tickets, price);
    const fees = cost({ ...own, monthly: 0 }, stripe, tickets, price);

    return { total, fees, plan: take - fees, processing: total - take };
}

/** The first ticket from which the other platform costs more, or null when it never does here. */
export function aheadFrom(theirs, ours, stripe, price, most) {
    const ahead = (count) => cost(theirs, stripe, count, price) > cost(ours, stripe, count, price);
    if (!ahead(most)) {
        return null;
    }
    let low = 1;
    let high = most;
    while (low < high) {
        const middle = Math.floor((low + high) / 2);
        if (ahead(middle)) {
            high = middle;
        } else {
            low = middle + 1;
        }
    }

    return low;
}

export function dollars(amount) {
    const figure = Math.abs(amount).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    return `${amount.toFixed(2) < 0 ? '−' : ''}$${figure}`;
}
