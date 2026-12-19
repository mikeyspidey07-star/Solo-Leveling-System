(function () {
  const KEY = 'titres_v1';
  const COUL = ['#94a3b8', '#34d399', '#60a5fa', '#a855f7', '#fbbf24'];
  const GN = ['Normal', 'Élite', 'Chevalier', 'Général', 'Maréchal'];
  const SEL = 'b, .nm > span:first-child, #player-name';
  let T = null, plan = false;

  const css = document.createElement('style');
  css.textContent = '.ombre{display:inline-block;margin-left:6px;padding:0 6px;border:1px solid;border-radius:9px;font-size:.62rem;font-weight:normal;white-space:nowrap;vertical-align:middle;line-height:1.5}';
  document.head.appendChild(css);

  function badge(t) {
    const c = COUL[t.g] || COUL[0], s = document.createElement('span');
    s.className = 'ombre';
    s.style.color = c; s.style.borderColor = c;
    if (t.g >= 3) s.style.boxShadow = '0 0 6px ' + c;
    s.title = 'Ombre active : ' + t.o + ' (' + GN[t.g] + ') : ' + t.e;
    s.textContent = '👤 ' + t.o + (t.g ? ' ' + '★'.repeat(t.g) : '');
    return s;
  }
  function decorer() {
    plan = false;
    if (!T) return;
    document.querySelectorAll(SEL).forEach(el => {
      if (el.dataset.titre) return;
      el.dataset.titre = '1';
      const nom = el.textContent.trim();
      if (Object.prototype.hasOwnProperty.call(T, nom) && T[nom] && T[nom].o) el.insertAdjacentElement('afterend', badge(T[nom]));
    });
  }
  function charger() {
    try {
      const c = JSON.parse(sessionStorage.getItem(KEY) || 'null');
      if (c && Date.now() - c.t < 120000) return Promise.resolve(c.m);
    } catch (e) {}
    return fetch('api_Titres.php').then(r => r.ok ? r.json() : {}).then(m => {
      try { sessionStorage.setItem(KEY, JSON.stringify({ t: Date.now(), m })); } catch (e) {}
      return m;
    });
  }
  charger().then(m => {
    T = m || {};
    decorer();
    new MutationObserver(() => { if (!plan) { plan = true; requestAnimationFrame(decorer); } })
      .observe(document.body, { childList: true, subtree: true });
  }).catch(() => {});
})();