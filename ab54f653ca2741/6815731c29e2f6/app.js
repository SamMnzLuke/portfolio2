(() => {
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));

  // Tema (el estado inicial lo aplica el script inline del <head>)
  const tbtn = $('#theme');
  const paint = () => {
    const dark = document.documentElement.classList.contains('dark');
    if (tbtn) { tbtn.textContent = dark ? '☀' : '☾'; tbtn.setAttribute('aria-label', dark ? 'Activar modo claro' : 'Activar modo oscuro'); }
  };
  if (tbtn) tbtn.addEventListener('click', () => {
    const next = document.documentElement.classList.contains('dark') ? 'light' : 'dark';
    document.documentElement.classList.toggle('dark', next === 'dark');
    try { localStorage.setItem('theme', next); } catch (e) {}
    document.cookie = 'theme=' + next + '; path=/; max-age=31536000; samesite=lax';
    paint();
  });
  paint();

  // Enlaces internos: en pantalla no se ve "#seccion" ni ninguna ruta, solo la URL limpia del sitio
  const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
  const clean = location.pathname + location.search;
  $$('a[href^="#"]').forEach(a => { a.dataset.go = a.getAttribute('href').slice(1); a.setAttribute('href', clean); });
  document.addEventListener('click', e => {
    const a = e.target.closest('a[data-go]');
    if (!a || e.defaultPrevented || e.metaKey || e.ctrlKey || e.shiftKey || e.button) return;
    const target = a.dataset.go ? document.getElementById(a.dataset.go) : null;
    if (!target) return;
    e.preventDefault();
    target.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'start' });
    target.setAttribute('tabindex', '-1'); target.focus({ preventScroll: true });
    history.replaceState(null, '', clean);
  });

  // Titular animado: escribe letra por letra, espera 2 s, borra letra por letra y sigue con la siguiente frase
  const hl = $('#typed');
  if (hl && !reduce) {
    let phrases = [];
    try { phrases = JSON.parse(hl.dataset.phrases || '[]').filter(Boolean).map(p => Array.from(p)); } catch (e) {}
    const out = $('.tw', hl);
    if (phrases.length) {
      const TYPE = 90, ERASE = 45, HOLD = 2000, GAP = 350;
      const wait = ms => new Promise(r => setTimeout(r, ms));
      const reserve = () => {                       // reserva la altura de la frase más larga para que la página no "salte"
        const keep = out.textContent; hl.style.minHeight = '';
        out.textContent = phrases.reduce((a, b) => (b.length > a.length ? b : a), []).join('');
        hl.style.minHeight = hl.offsetHeight + 'px'; out.textContent = keep;
      };
      let rt = 0; reserve();
      addEventListener('resize', () => { clearTimeout(rt); rt = setTimeout(reserve, 200); });
      (async () => {
        out.textContent = ''; await wait(300);
        for (let i = 0; ; i = (i + 1) % phrases.length) {
          const p = phrases[i];
          for (let n = 1; n <= p.length; n++) { out.textContent = p.slice(0, n).join(''); await wait(TYPE); }
          if (phrases.length === 1) return;          // una sola frase: se escribe y se queda
          await wait(HOLD);
          for (let n = p.length - 1; n >= 0; n--) { out.textContent = p.slice(0, n).join(''); await wait(ERASE); }
          await wait(GAP);
        }
      })();
    }
  }

  // Menú móvil
  const mb = $('#menu-btn'), menu = $('#menu');
  if (mb && menu) {
    mb.addEventListener('click', () => { const o = menu.classList.toggle('open'); mb.setAttribute('aria-expanded', o); });
    $$('a', menu).forEach(a => a.addEventListener('click', () => { menu.classList.remove('open'); mb.setAttribute('aria-expanded', 'false'); }));
  }

  // Biografía interactiva (tabs)
  const tabs = $$('[role=tab]');
  tabs.forEach(t => t.addEventListener('click', () => {
    tabs.forEach(x => { const on = x === t; x.setAttribute('aria-selected', on); $('#' + x.getAttribute('aria-controls')).hidden = !on; });
  }));

  // Filtros: botones [data-filter] dentro de [data-filter-group="<selector de items>"]; items con [data-cat]
  $$('[data-filter-group]').forEach(g => {
    const items = $$(g.dataset.filterGroup);
    $$('[data-filter]', g).forEach(b => b.addEventListener('click', () => {
      $$('[data-filter]', g).forEach(x => x.setAttribute('aria-pressed', x === b));
      items.forEach(i => { i.hidden = b.dataset.filter !== 'all' && i.dataset.cat !== b.dataset.filter; });
    }));
  });

  // Diálogos nativos (accesibles: Esc, foco y fondo inerte)
  $$('dialog').forEach(d => d.addEventListener('click', e => { if (e.target === d) d.close(); }));
  $$('[data-open]').forEach(b => b.addEventListener('click', () => $('#' + b.dataset.open).showModal()));
  $$('[data-close]').forEach(b => b.addEventListener('click', () => b.closest('dialog').close()));

  // Certificados: carga por bloques, búsqueda y visor (miniatura al instante, imagen completa solo al abrir)
  const list = $('#cert-list');
  if (list) {
    const lb = $('#lightbox'), body = $('#lb-body'), title = $('#lb-title'), meta = $('#lb-meta');
    const more = $('#cert-more'), search = $('#cert-q'), status = $('#cert-status'), empty = $('#cert-empty');
    const api = list.dataset.api;
    let cur = 0, q = '', next = more.dataset.next || '', busy = false, seq = 0, timer = 0, total = 0;
    const items = () => $$('[data-cert]', list);

    const show = i => {
      const all = items(); cur = (i + all.length) % all.length; const c = all[cur].dataset;
      title.textContent = c.title; meta.textContent = c.meta; body.innerHTML = '';
      if (c.mime === 'application/pdf') {
        const f = document.createElement('iframe'); f.src = c.src; f.title = c.title; body.appendChild(f); return;
      }
      const img = new Image(); img.className = 'full'; img.alt = 'Certificado: ' + c.title; img.src = c.thumb; body.appendChild(img);
      if (c.src !== c.thumb) { const big = new Image(); big.onload = () => { if (body.contains(img)) img.src = c.src; }; big.src = c.src; }
    };
    list.addEventListener('click', e => { const b = e.target.closest('[data-cert]'); if (b) { show(items().indexOf(b)); lb.showModal(); } });
    $('#lb-prev').addEventListener('click', () => show(cur - 1));
    $('#lb-next').addEventListener('click', () => show(cur + 1));
    lb.addEventListener('keydown', e => { if (e.key === 'ArrowRight') show(cur + 1); if (e.key === 'ArrowLeft') show(cur - 1); });
    lb.addEventListener('close', () => { body.innerHTML = ''; });

    const load = async reset => {
      if (!reset && busy) return;
      const my = ++seq; busy = true; more.disabled = true;
      try {
        const r = await fetch(api + '?q=' + encodeURIComponent(q) + (reset || !next ? '' : '&before=' + next), { headers: { Accept: 'application/json' } });
        if (!r.ok) throw new Error();
        const d = await r.json();
        if (my !== seq) return;                        // llegó una búsqueda más nueva: se descarta esta respuesta
        if (reset) list.innerHTML = '';
        list.insertAdjacentHTML('beforeend', d.html);
        next = d.next || ''; total = d.total; more.hidden = !next;
        empty.hidden = items().length > 0;
        status.textContent = items().length ? 'Mostrando ' + items().length.toLocaleString('es-MX') + ' de ' + total.toLocaleString('es-MX') : '';
      } catch (e) {
        if (my === seq) status.textContent = 'No se pudo cargar. Revisa tu conexión e inténtalo de nuevo.';
      } finally {
        if (my === seq) { busy = false; more.disabled = false; }
      }
    };
    more.addEventListener('click', () => load(false));
    search.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(() => { q = search.value.trim(); next = ''; load(true); }, 350); });
  }
})();
