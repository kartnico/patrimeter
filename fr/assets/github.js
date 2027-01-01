// GitHub shortcut at the top of the documentation: Zensical asks GitHub for the latest version once, then keeps it for
// the whole life of the tab, and in every tab opened from it: a new version stays unseen. Forgotten after an hour, it is
// asked for again. In the head of the page (overrides/main.html): it runs before the script of Zensical.
(() => {
    const KEY = 'patrimeter.github';
    const HOUR = 3_600_000;
    try {
        if (Date.now() - Number(sessionStorage.getItem(KEY)) > HOUR) {
            Object.keys(sessionStorage)
                .filter((key) => key.endsWith('.__source'))
                .forEach((key) => sessionStorage.removeItem(key));
            sessionStorage.setItem(KEY, String(Date.now()));
        }
    } catch {
        // Storage refused by the browser: Zensical then keeps nothing either.
    }
})();
