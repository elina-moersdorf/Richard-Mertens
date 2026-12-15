/* =========================================================
   Online-Formular Scheidung (DE/EN/RU): fünf Schritte und Zusatzfragen
   Prüfen und Senden übernimmt script.js (gemeinsam mit dem Kontaktformular).
   Es wird nichts im Browser gespeichert.
   ========================================================= */
(() => {
  'use strict';

  const form = document.getElementById('formular');
  if (!form) return;

  const steps = [...form.querySelectorAll('.fstep')];
  const items = [...document.querySelectorAll('.fnav__item')];
  const count = document.querySelector('[data-step-count]');
  const name = document.querySelector('[data-step-name]');
  const progress = document.querySelector('.fprog');
  const bar = document.querySelector('.fprog__bar span');
  const nav = document.querySelector('.site-nav');
  const stepText = {
    en: (i, n) => `Step ${i} of ${n}`,
    ru: (i, n) => `Шаг ${i} из ${n}`,
  }[document.documentElement.lang] || ((i, n) => `Schritt ${i} von ${n}`);
  let current = 0;
  let reached = 0;   // weitester Schritt, der schon geöffnet war

  // Formular knapp unter die Navigation holen (mobil samt Fortschrittsbalken)
  const toTop = (el) => {
    const gap = nav.offsetHeight + (progress.offsetHeight ? progress.offsetHeight + 34 : 28);
    window.scrollTo(0, el.getBoundingClientRect().top + window.scrollY - gap);
  };

  const show = (index, move = true) => {
    current = index;
    reached = Math.max(reached, index);
    steps.forEach((step, i) => step.classList.toggle('is-current', i === index));
    items.forEach((item, i) => {
      if (i === index) item.setAttribute('aria-current', 'step');
      else item.removeAttribute('aria-current');
      item.disabled = i > reached;
    });
    count.textContent = stepText(index + 1, steps.length);
    name.textContent = items[index].querySelector('.fnav__label').textContent;
    bar.style.width = `${((index + 1) / steps.length) * 100}%`;
    if (move) {
      toTop(form);
      steps[index].querySelector('.fstep__title').focus({ preventScroll: true });
    }
  };

  // Schritt prüfen: script.js prüft jedes Feld bei „blur“ und zeigt den Hinweis an
  const stepValid = (index) => {
    const invalid = [...steps[index].querySelectorAll('.field input, .field textarea')]
      .filter((field) => !field.disabled && !field.validity.valid);
    invalid.forEach((field) => field.dispatchEvent(new Event('blur')));
    if (invalid.length) invalid[0].focus();
    return !invalid.length;
  };
  const next = () => {
    if (current < steps.length - 1 && stepValid(current)) show(current + 1);
  };

  form.addEventListener('click', (event) => {
    if (event.target.closest('[data-next]')) next();
    if (event.target.closest('[data-prev]')) show(current - 1);
  });
  items.forEach((item, i) => item.addEventListener('click', () => {
    if (i < current || stepValid(current)) show(i);
  }));

  // Enter-Taste: weiter zum nächsten Schritt statt vorzeitig absenden
  form.addEventListener('keydown', (event) => {
    if (event.key !== 'Enter' || current === steps.length - 1) return;
    if (!event.target.matches('input')) return;
    event.preventDefault();
    next();
  });

  // Zusatzfragen: nur bei passender Antwort sichtbar; ausgeblendete Felder werden nicht mitgesendet
  const syncConditions = () => {
    form.querySelectorAll('.cond').forEach((box) => {
      const answer = form.querySelector(`input[name="${box.dataset.when}"]:checked`);
      const open = Boolean(answer) && answer.value === box.dataset.is;
      box.classList.toggle('is-open', open);
      box.querySelectorAll('input, textarea').forEach((field) => { field.disabled = !open; });
    });
    // umgekehrt: Felder sind sichtbar, bis das Kästchen angehakt ist (gleiche Anschrift)
    form.querySelectorAll('[data-hide-if]').forEach((box) => {
      box.hidden = form.querySelector(`input[name="${box.dataset.hideIf}"]`).checked;
      box.querySelectorAll('input').forEach((field) => { field.disabled = box.hidden; });
    });
  };
  form.addEventListener('change', (event) => {
    if (event.target.matches('[type="radio"], [type="checkbox"]')) syncConditions();
  });

  // Geburtsdaten: Punkte beim Tippen ergänzen (TT.MM.JJJJ)
  form.addEventListener('input', (event) => {
    const field = event.target;
    if (!field.matches('[data-date]') || /^delete/.test(event.inputType || '')) return;
    if (field.selectionStart !== field.value.length) return;   // Korrektur mitten im Datum
    field.value = field.value
      .replace(/[^0-9.]/g, '')
      .replace(/^(\d{2})(\d)/, '$1.$2')
      .replace(/^(\d{1,2}\.\d{2})(\d)/, '$1.$2')
      .slice(0, 10);
  });

  // Ereignisse aus script.js
  form.addEventListener('form:invalid', (event) => {
    const index = steps.findIndex((step) => step.contains(event.detail));
    if (index > -1 && index !== current) show(index, false);
  });
  form.addEventListener('form:sent', () => {
    const done = document.querySelector('.fdone');
    form.hidden = true;
    progress.hidden = true;
    document.querySelector('.fform__req').hidden = true;
    items.forEach((item) => { item.disabled = true; item.removeAttribute('aria-current'); });
    done.hidden = false;
    toTop(done);
    done.querySelector('.fstep__title').focus({ preventScroll: true });
  });

  syncConditions();
  show(0, false);
})();
