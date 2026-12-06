(() => {
  const form = document.getElementById('cert-form');
  if (!form) return;
  const input = form.querySelector('#f-file'), btn = form.querySelector('button[type=submit]');
  const bar = document.getElementById('cert-progress'), status = document.getElementById('cert-status'), errs = document.getElementById('cert-errors');
  const BASE = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/';
  const FULL_W = 1600, THUMB_W = 480, POOL = 2;

  let pdfReady = null;
  const loadPdfJs = () => pdfReady || (pdfReady = new Promise((ok, fail) => {
    if (window.pdfjsLib) return ok();
    const s = document.createElement('script'); s.src = BASE + 'pdf.min.js';
    s.onload = () => { window.pdfjsLib.GlobalWorkerOptions.workerSrc = BASE + 'pdf.worker.min.js'; ok(); };
    s.onerror = () => fail(new Error('No se pudo cargar el conversor de PDF'));
    document.head.appendChild(s);
  }));

  const scaled = (src, w, h, maxW) => {
    const k = Math.min(1, maxW / w), c = document.createElement('canvas');
    c.width = Math.max(1, Math.round(w * k)); c.height = Math.max(1, Math.round(h * k));
    const x = c.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height);
    x.imageSmoothingQuality = 'high'; x.drawImage(src, 0, 0, c.width, c.height);
    return c;
  };
  const encode = async (canvas, q) => {            // WebP si el navegador lo soporta; si no, JPEG
    let b = await new Promise(r => canvas.toBlob(r, 'image/webp', q));
    if (!b || b.type !== 'image/webp') b = await new Promise(r => canvas.toBlob(r, 'image/jpeg', q));
    return b;
  };
  const sourceCanvas = async f => {
    if (f.type === 'application/pdf') {
      await loadPdfJs();
      const pdf = await window.pdfjsLib.getDocument({ data: await f.arrayBuffer() }).promise;
      const page = await pdf.getPage(1), base = page.getViewport({ scale: 1 });
      const vp = page.getViewport({ scale: Math.min(3, FULL_W / base.width) });
      const c = document.createElement('canvas'); c.width = Math.floor(vp.width); c.height = Math.floor(vp.height);
      const x = c.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height);
      await page.render({ canvasContext: x, viewport: vp }).promise;
      await pdf.destroy();
      return c;
    }
    let bmp;
    try { bmp = await createImageBitmap(f, { imageOrientation: 'from-image' }); } catch (e) { bmp = await createImageBitmap(f); }
    const c = scaled(bmp, bmp.width, bmp.height, FULL_W); bmp.close && bmp.close();
    return c;
  };
  const prepare = async f => {
    const c = await sourceCanvas(f);
    return { full: await encode(c, 0.82), thumb: await encode(scaled(c, c.width, c.height, THUMB_W), 0.75) };
  };
  const ext = b => (b.type === 'image/webp' ? 'webp' : 'jpg');
  const nameOf = f => f.name.replace(/\.[^.]+$/, '').replace(/[_\-\s]+/g, ' ').trim() || 'Certificado';

  const upload = async (f, single) => {
    const fd = new FormData(), el = form.elements;
    fd.append('csrf', el.csrf.value); fd.append('action', 'add_cert'); fd.append('ajax', '1');
    fd.append('issuer', el.issuer.value); fd.append('date', el.date.value);
    fd.append('title', (single && el.title.value.trim()) || nameOf(f));
    let p = null;
    try { p = await prepare(f); } catch (e) { p = null; }          // si falla, se envía el original y el servidor intenta optimizarlo
    if (p) { fd.append('file', p.full, 'c.' + ext(p.full)); fd.append('thumb', p.thumb, 't.' + ext(p.thumb)); }
    else fd.append('file', f, f.name);
    const r = await fetch(location.pathname, { method: 'POST', body: fd });
    const t = await r.text(); let d = null; try { d = JSON.parse(t); } catch (e) {}
    if (!r.ok || !d || !d.ok) throw new Error((d && d.error) || (r.ok ? 'Respuesta inesperada del servidor (¿el archivo supera el límite de tu hosting?)' : 'Error ' + r.status));
  };

  form.addEventListener('submit', async e => {
    const files = Array.from(input.files);
    if (!files.length) return;
    e.preventDefault();
    btn.disabled = true; errs.innerHTML = ''; bar.hidden = false; bar.max = files.length; bar.value = 0;
    let done = 0, ok = 0; const queue = files.slice(), failed = [];
    const worker = async () => {
      while (queue.length) {
        const f = queue.shift();
        try { await upload(f, files.length === 1); ok++; } catch (err) { failed.push(f.name + ': ' + err.message); }
        done++; bar.value = done; status.className = 'okmsg'; status.textContent = 'Subiendo… ' + done + ' de ' + files.length;
      }
    };
    await Promise.all(Array.from({ length: Math.min(POOL, files.length) }, worker));
    status.textContent = 'Listo: ' + ok + ' subido' + (ok === 1 ? '' : 's') + (failed.length ? ', ' + failed.length + ' con error:' : '.');
    status.className = failed.length ? 'err' : 'okmsg';
    failed.slice(0, 50).forEach(m => { const li = document.createElement('li'); li.textContent = m; errs.appendChild(li); });
    btn.disabled = false;
    if (!failed.length) location.reload();
  });
})();
