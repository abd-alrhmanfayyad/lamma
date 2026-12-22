// Set the theme before the first paint to avoid a flash.
const page = document.documentElement;
const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
page.dataset.theme = prefersDark ? 'dark' : 'light';
try {
    const savedTheme = localStorage.getItem('lamma-theme');
    // Only a saved light or dark choice overrides the device preference.
    if (savedTheme === 'light' || savedTheme === 'dark') page.dataset.theme = savedTheme;
} catch {
    // The browser may block storage.
}
