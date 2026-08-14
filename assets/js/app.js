(function () {

  var STORAGE_KEY = 'theme';

  var DEFAULT_THEME = 'dark';



  function getTheme() {

    var saved = localStorage.getItem(STORAGE_KEY);

    return saved === 'light' || saved === 'dark' ? saved : DEFAULT_THEME;

  }



  function otherTheme(theme) {

    return theme === 'dark' ? 'light' : 'dark';

  }



  function applyTheme(theme) {

    document.documentElement.setAttribute('data-theme', theme);

    localStorage.setItem(STORAGE_KEY, theme);

    updateToggle(theme);

  }



  function updateToggle(theme) {

    var btn = document.getElementById('theme-toggle');

    if (!btn) return;

    var next = otherTheme(theme);

    var icon = btn.querySelector('.theme-toggle-icon');

    if (icon) {

      icon.textContent = theme === 'dark' ? '\u2600' : '\u263E';

    }

    btn.setAttribute('aria-label', 'Switch to ' + next + ' mode');

    btn.title = 'Switch to ' + next + ' mode';

  }



  applyTheme(getTheme());



  var toggle = document.getElementById('theme-toggle');

  if (toggle) {

    toggle.addEventListener('click', function () {

      applyTheme(otherTheme(getTheme()));

    });

  }



  function eyeOpenSvg() {

    return (

      '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +

      '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>'

    );

  }



  function eyeClosedSvg() {

    return (

      '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +

      '<path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"></path>' +

      '<path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"></path>' +

      '<line x1="1" y1="1" x2="23" y2="23"></line></svg>'

    );

  }



  function wrapPasswordInput(input) {

    if (input.dataset.passwordToggle === '1' || input.closest('.password-wrap')) {

      return;

    }

    input.dataset.passwordToggle = '1';



    var wrap = document.createElement('div');

    wrap.className = 'password-wrap';

    input.parentNode.insertBefore(wrap, input);

    wrap.appendChild(input);



    var btn = document.createElement('button');

    btn.type = 'button';

    btn.className = 'password-toggle';

    btn.setAttribute('aria-label', 'Show password');

    btn.innerHTML = eyeOpenSvg();

    wrap.appendChild(btn);



    btn.addEventListener('click', function () {

      var show = input.type === 'password';

      input.type = show ? 'text' : 'password';

      btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');

      btn.innerHTML = show ? eyeClosedSvg() : eyeOpenSvg();

    });

  }



  document.querySelectorAll('input[type="password"]').forEach(wrapPasswordInput);

})();

