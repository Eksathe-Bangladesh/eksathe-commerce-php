(() => {
 const body = document.body;
 const savedTheme = localStorage.getItem('eksathe-theme');
 if (savedTheme === 'dark') body.classList.add('dark');
 const themeButton = document.getElementById('themeToggle');
 if (themeButton) themeButton.addEventListener('click', () => {
   body.classList.toggle('dark');
   localStorage.setItem('eksathe-theme', body.classList.contains('dark') ? 'dark' : 'light');
 });
})();
