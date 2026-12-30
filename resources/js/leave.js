/** Closes a page that was opened over another one: back to where the person was, or Home when there is nothing before it. */
export const leave = (router) => (history.state?.back ? router.back() : router.push({ name: 'home' }));
