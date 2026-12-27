/** How many cards stand in one row on a computer, so that the last row is as full as possible. options: the allowed numbers, best first. */
export const columns = (n, options) => (n <= Math.min(...options) ? Math.max(1, n) : options.reduce((best, c) => ((c - (n % c)) % c < (best - (n % best)) % best ? c : best)));
