(() => {
 const body = document.body;
 const savedTheme = localStorage.getItem('eksathe-theme');
 if (savedTheme === 'dark') body.classList.add('dark');
 const themeButton = document.getElementById('themeToggle');
 if (themeButton) themeButton.addEventListener('click', () => {
   body.classList.toggle('dark');
   localStorage.setItem('eksathe-theme', body.classList.contains('dark') ? 'dark' : 'light');
 });
 document.addEventListener('submit', event => {
   const form = event.target;
   if (!(form instanceof HTMLFormElement) || form.method.toLowerCase() !== 'post') return;
   if (form.dataset.submitting === 'true') {
     event.preventDefault();
     return;
   }
   const button = event.submitter;
   if (!(button instanceof HTMLButtonElement)) return;
   form.dataset.submitting = 'true';
   button.disabled = true;
   button.setAttribute('aria-busy', 'true');
   button.textContent = 'অপেক্ষা করুন…';
 });
})();
