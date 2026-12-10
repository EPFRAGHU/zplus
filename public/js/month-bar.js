// Pin-month bar (owner, 7 Dec 2026): loads month colours for a financial year, scroll/drag/swipe/arrow keys,
// click a month to open its panel (Prepare / Check / Submit / Track, history, Pin month).
(function () {
  const bar = document.getElementById('monthBar');
  if (!bar) return;
  const track = bar.querySelector('.mb-track');
  const panel = bar.querySelector('.mb-panel');
  const fyLabel = bar.querySelector('[data-mb-fylabel]');
  let fy = parseInt(bar.dataset.fy, 10);
  let selected = bar.dataset.selected;
  const pinned = bar.dataset.pinned;
  const names = {done: 'Submitted', pending: 'Pending', draft: 'Draft', none: 'No work'};
  const thisMonth = new Date().toISOString().slice(0, 7);

  function message(text, retry) {
    track.innerHTML = '';
    const m = document.createElement('div');
    m.className = 'mb-msg small ' + (retry ? 'text-danger' : 'text-muted');
    m.textContent = text;
    if (retry) {
      const b = document.createElement('button');
      b.type = 'button'; b.className = 'btn btn-link btn-sm p-0 ms-2'; b.textContent = 'Try again';
      b.addEventListener('click', load);
      m.appendChild(b);
    }
    track.appendChild(m);
  }

  function load() {
    message('Loading months…');
    fyLabel.textContent = 'FY ' + fy + '-' + String(fy + 1).slice(2);
    fetch(bar.dataset.statuses + '?fy=' + fy, {headers: {Accept: 'application/json'}, credentials: 'same-origin'})
      .then(r => { if (!r.ok) throw new Error(r.status); return r.json(); })
      .then(data => {
        if (!data.months || !data.months.length) { message('No months to show.'); return; }
        track.innerHTML = '';
        data.months.forEach(m => {
          const b = document.createElement('button');
          b.type = 'button';
          b.className = 'mb-month ' + m.status + (m.key === selected ? ' selected' : '') + (m.key === thisMonth ? ' now' : '');
          b.dataset.key = m.key;
          b.setAttribute('role', 'option');
          b.setAttribute('aria-selected', m.key === selected ? 'true' : 'false');
          b.title = m.label + ' ' + m.year + ': ' + m.text + (m.key === pinned ? ' (pinned)' : '');
          b.innerHTML = '<span class="mb-m"></span><span class="mb-y"></span><span class="mb-s"></span>';
          b.querySelector('.mb-m').textContent = (m.key === pinned ? '📌 ' : '') + m.label;
          b.querySelector('.mb-y').textContent = m.year;
          b.querySelector('.mb-s').textContent = m.short || names[m.status] || '';
          b.addEventListener('click', () => { if (!moved) open(m.key); });
          track.appendChild(b);
        });
        const sel = track.querySelector('.selected') || track.querySelector('.now');
        if (sel) sel.scrollIntoView({block: 'nearest', inline: 'center'});
      })
      .catch(() => message('Could not load the months.', true));
  }

  function open(key) {
    selected = key;
    track.querySelectorAll('.mb-month').forEach(x => {
      x.classList.toggle('selected', x.dataset.key === key);
      x.setAttribute('aria-selected', x.dataset.key === key ? 'true' : 'false');
    });
    panel.hidden = false;
    panel.innerHTML = '<div class="text-muted small">Loading ' + key + '…</div>';
    fetch(bar.dataset.panel + '?month=' + key, {credentials: 'same-origin'})
      .then(r => { if (!r.ok) throw new Error(r.status); return r.text(); })
      .then(html => { panel.innerHTML = html; })
      .catch(() => { panel.innerHTML = '<div class="text-danger small">Could not load this month. Please try again.</div>'; });
  }

  panel.addEventListener('click', e => { if (e.target.closest('[data-mb-close]')) panel.hidden = true; });
  bar.querySelectorAll('[data-mb-fy]').forEach(b => b.addEventListener('click', () => { fy += parseInt(b.dataset.mbFy, 10); load(); }));

  // Mouse wheel scrolls sideways; drag with the mouse; touch swipe works natively.
  track.addEventListener('wheel', e => { if (Math.abs(e.deltaY) > Math.abs(e.deltaX)) { track.scrollLeft += e.deltaY; e.preventDefault(); } }, {passive: false});
  let down = false, startX = 0, startScroll = 0, moved = false;
  track.addEventListener('mousedown', e => { down = true; moved = false; startX = e.pageX; startScroll = track.scrollLeft; });
  window.addEventListener('mousemove', e => { if (!down) return; const dx = e.pageX - startX; if (Math.abs(dx) > 5) { moved = true; track.scrollLeft = startScroll - dx; } });
  window.addEventListener('mouseup', () => { down = false; setTimeout(() => { moved = false; }, 0); });

  // Arrow keys move between months; Enter opens; Home/End jump.
  track.addEventListener('keydown', e => {
    const items = [...track.querySelectorAll('.mb-month')];
    if (!items.length) return;
    let i = items.findIndex(x => x === document.activeElement);
    if (i < 0) i = Math.max(0, items.findIndex(x => x.classList.contains('selected')));
    const go = {ArrowRight: i + 1, ArrowLeft: i - 1, Home: 0, End: items.length - 1}[e.key];
    if (go === undefined) return;
    e.preventDefault();
    if (go < 0) { fy -= 1; load(); return; }
    if (go >= items.length) { fy += 1; load(); return; }
    items[go].focus();
    items[go].scrollIntoView({block: 'nearest', inline: 'nearest'});
  });

  load();
})();
