try {
  const theme = localStorage.getItem('pulse-theme');
  if (theme === 'light' || theme === 'dark') {
    document.querySelector('meta[name="color-scheme"]').content = theme;
    document.documentElement.dataset.theme = theme;
  }
} catch { /* Follow the system when storage is unavailable. */ }
