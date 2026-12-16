(() => {
  const root = document.querySelector('[data-enroll]');
  const form = root && root.querySelector('[data-enroll-form]');
  if (!form) return;
  const $ = (s) => root.querySelector(s);
  const steps = [...form.querySelectorAll('[data-step]')];
  const alertBox = $('[data-alert]');
  const next = $('[data-next]');
  const submit = $('[data-submit]');
  const MAX = 10 * 1024 * 1024;
  const RETE = 'Connessione non riuscita. I tuoi dati sono ancora nel modulo: riprova.';
  const anno = new Date().getFullYear();
  root.querySelectorAll('[data-anno]').forEach((el) => { el.textContent = anno; });

  /* ---------- Anteprima tessera e causale ---------- */
  const nomeIntero = () => `${form.nome.value} ${form.cognome.value}`.replace(/\s+/g, ' ').trim();
  const aggiornaNome = () => {
    const n = nomeIntero();
    $('[data-card-name]').textContent = n || 'Nome Cognome';
    const causale = `Quota associativa ${anno} ${n}`.trim();
    $('[data-causale]').textContent = causale;
    $('[data-causale-copy]').setAttribute('data-copy', causale);
  };
  form.nome.addEventListener('input', aggiornaNome);
  form.cognome.addEventListener('input', aggiornaNome);

  /* ---------- Minorenni ---------- */
  const minor = $('[data-minor]');
  const aggiornaEta = () => {
    const [a, m, g] = form.data_nascita.value.split('-').map(Number);
    const oggi = new Date();
    const meno18 = a > 1900 && new Date(a + 18, m - 1, g) > oggi && new Date(a + 14, m - 1, g) <= oggi;
    minor.hidden = !meno18;
    minor.disabled = !meno18;
  };
  form.data_nascita.addEventListener('input', aggiornaEta);

  /* ---------- Errori ---------- */
  const setErr = (nome, testo) => {
    const p = document.getElementById(`e-${nome}`);
    if (!p) return;
    p.textContent = testo || '';
    p.hidden = !testo;
    form.querySelectorAll(`[name="${nome}"]`).forEach((i) => (testo ? i.setAttribute('aria-invalid', 'true') : i.removeAttribute('aria-invalid')));
  };
  const setAlert = (testo) => { alertBox.textContent = testo || ''; alertBox.hidden = !testo; if (testo) alertBox.focus(); };
  const nomiDi = (step) => [...new Set([...step.querySelectorAll('[name]')].map((i) => i.name))];
  const mostraErrori = (errori) => {
    const primo = [...form.querySelectorAll('[name]')].find((i) => errori[i.name]);
    Object.entries(errori).forEach(([n, t]) => setErr(n, t));
    if (!primo) return;
    vai(primo.closest('[data-step]'), false);
    primo.focus();
    primo.scrollIntoView({ block: 'center' });
  };
  form.addEventListener('input', (e) => { if (e.target.name) setErr(e.target.name, ''); });

  /* ---------- Passi ---------- */
  const vai = (step, focus = true) => {
    steps.forEach((s) => { s.hidden = s !== step; });
    if (focus) {
      step.querySelector('h2').focus({ preventScroll: true });
      step.scrollIntoView({ block: 'start' });
    }
  };
  const invia = async (dati) => {
    const r = await fetch(form.getAttribute('action'), { method: 'POST', body: dati, headers: { Accept: 'application/json' } });
    return r.json();
  };
  const occupato = (btn, si) => { btn.disabled = si; btn.setAttribute('aria-busy', String(si)); };

  next.addEventListener('click', async () => {
    setAlert('');
    const dati = new FormData(form);
    dati.delete('pagamento'); dati.delete('documento');
    dati.set('verifica', '1'); // il server controlla i dati senza registrare nulla
    occupato(next, true);
    try {
      const r = await invia(dati);
      const nomi = nomiDi(steps[0]);
      const errori = Object.fromEntries(Object.entries(r.errori || {}).filter(([n]) => nomi.includes(n)));
      nomi.forEach((n) => setErr(n, ''));
      if (!r.ok) setAlert(r.messaggio);
      else if (Object.keys(errori).length) mostraErrori(errori);
      else vai(steps[1]);
    } catch { setAlert(RETE); }
    occupato(next, false);
  });
  $('[data-back]').addEventListener('click', () => vai(steps[0]));

  /* ---------- Allegati ---------- */
  form.querySelectorAll('input[type="file"]').forEach((input) => {
    input.addEventListener('change', () => {
      let f = input.files[0];
      let errore = '';
      if (f && f.size > MAX) errore = 'Il file supera i 10 MB.';
      else if (f && !input.accept.split(',').includes(f.type)) errore = 'Formato non accettato: usa PDF, JPG, PNG o WebP.';
      if (errore) { input.value = ''; f = null; }
      setErr(input.name, errore);
      const box = input.closest('.upload');
      box.classList.toggle('has-file', !!f);
      box.querySelector('[data-file-name]').textContent = f ? f.name : 'Scegli un file';
    });
  });

  /* ---------- Invio ---------- */
  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!steps[0].hidden) { next.click(); return; } // Invio da tastiera al primo passo
    if (submit.disabled) return;
    setAlert('');
    occupato(submit, true);
    $('[data-wait]').hidden = false;
    try {
      const r = await invia(new FormData(form));
      if (r.ok) fatto(r);
      else if (r.errori) mostraErrori(r.errori);
      else setAlert(r.messaggio);
    } catch { setAlert(RETE); }
    $('[data-wait]').hidden = true;
    occupato(submit, false);
  });

  const fatto = (r) => {
    const done = $('[data-done]');
    $('[data-done-code]').textContent = r.codice;
    $('[data-done-mail]').textContent = r.email_inviata
      ? `Abbiamo inviato la tessera anche a ${r.email}. Se non la vedi, controlla nello spam.`
      : `Non siamo riusciti a inviarla a ${r.email}: ${r.pdf ? 'scaricala ora da qui' : 'scrivici a info@symphonyfactory.it e te la mandiamo'}.`;
    const a = $('[data-done-pdf]');
    if (r.pdf) {
      const byte = Uint8Array.from(atob(r.pdf), (c) => c.charCodeAt(0));
      a.href = URL.createObjectURL(new Blob([byte], { type: 'application/pdf' }));
      a.download = r.file;
    } else a.hidden = true;
    root.querySelector('.tessera__code').textContent = r.codice;
    $('[data-card-note]').hidden = true;
    form.reset();
    form.hidden = true;
    done.hidden = false;
    done.querySelector('h2').focus({ preventScroll: true });
    done.scrollIntoView({ block: 'center' });
  };
})();
