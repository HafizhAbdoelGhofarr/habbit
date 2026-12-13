/**
 * Habitday — Frontend
 * Data diambil dan disimpan via REST API (PHP backend).
 */

// ─── Konfigurasi ──────────────────────────────────────────────────────────────
// Deteksi base path otomatis — bekerja di /habbit/, /habbit/index.html, dll.
const API_BASE = (() => {
  // Ambil path direktori: hapus nama file di akhir jika ada (misal index.html)
  let path = window.location.pathname;
  // Jika path berakhir dengan /, pakai langsung; jika ada nama file, hapus
  if (!path.endsWith('/')) {
    path = path.substring(0, path.lastIndexOf('/') + 1);
  }
  // Hapus trailing slash lalu tambah /api
  return path.replace(/\/$/, '') + '/api';
})();

// ─── DOM refs ─────────────────────────────────────────────────────────────────
const habitListEl   = document.querySelector('#habitList');
const habitCountEl  = document.querySelector('#habitCount');
const modal         = document.querySelector('#habitDialog');
const habitForm     = document.querySelector('#habitForm');
const nameInput     = document.querySelector('#newHabitName');
const appStatus     = document.querySelector('#appStatus');
const saveIndicator = document.querySelector('.save-indicator');

// ─── Tanggal & Format ─────────────────────────────────────────────────────────
const dateKey = date => {
  const y = date.getFullYear();
  const m = String(date.getMonth() + 1).padStart(2, '0');
  const d = String(date.getDate()).padStart(2, '0');
  return `${y}-${m}-${d}`;
};
const today        = new Date();
const todayKey     = dateKey(today);
const fullDate     = new Intl.DateTimeFormat('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
const shortDate    = new Intl.DateTimeFormat('id-ID', { weekday: 'long', day: 'numeric', month: 'long' });
const weekDayShort = new Intl.DateTimeFormat('id-ID', { weekday: 'short' });
const weekDayLong  = new Intl.DateTimeFormat('id-ID', { weekday: 'long' });

// ─── State lokal (cache dari API) ─────────────────────────────────────────────
let state = {
  habits: [],         // Array<{ id, name, category, reminder_time, ... }>
  history: {}         // { 'YYYY-MM-DD': Set<habitId> }
};
const selectedFilter = { value: 'all' };
const selectedDate   = new Date(today.getFullYear(), today.getMonth(), today.getDate());

// ─── Helpers ──────────────────────────────────────────────────────────────────
function escapeHTML(value) {
  return String(value).replace(/[&<>"']/g, c => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
  })[c]);
}

function announce(message) {
  appStatus.textContent = '';
  window.requestAnimationFrame(() => { appStatus.textContent = message; });
}

function minutesFor(value) {
  const match = /^([01]\d|2[0-3]):([0-5]\d)/.exec(value || '');
  return match ? Number(match[1]) * 60 + Number(match[2]) : null;
}

function formatTime(value) {
  if (minutesFor(value) === null) return 'Fleksibel';
  return String(value).substring(0, 5).replace(':', '.');
}

function completedFor(key) {
  return state.history[key] || new Set();
}

function datesForWeek() {
  return Array.from({ length: 7 }, (_, i) => {
    const d = new Date(today.getFullYear(), today.getMonth(), today.getDate());
    d.setDate(d.getDate() - 6 + i);
    return d;
  });
}

function setSaveStatus(ok) {
  if (ok) {
    saveIndicator.innerHTML = '<i aria-hidden="true"></i> Tersimpan';
  } else {
    saveIndicator.textContent = 'Gagal menyimpan';
  }
}

// ─── API calls ────────────────────────────────────────────────────────────────
async function apiFetch(path, options = {}) {
  const defaults = {
    headers: { 'Content-Type': 'application/json', Accept: 'application/json' }
  };
  const res = await fetch(API_BASE + path, { ...defaults, ...options });
  if (!res.ok) {
    const err = await res.json().catch(() => ({}));
    throw new Error(err.error || `HTTP ${res.status}`);
  }
  return res.status === 204 ? null : res.json();
}

/** Muat semua habits aktif dari server */
async function loadHabits() {
  state.habits = await apiFetch('/habits');
}

/** Muat completions untuk 7 hari terakhir dan hari ini */
async function loadCompletions() {
  // Reset history
  state.history = {};
  const rows = await apiFetch('/completions'); // 7 hari
  // rows = [{ habit_id, completed_on, count }] — agregat per tanggal
  // Kita perlu detail per tanggal; ambil masing-masing hari yang perlu
  const days = datesForWeek().map(d => dateKey(d));
  await Promise.all(days.map(async day => {
    const items = await apiFetch(`/completions?date=${day}`);
    state.history[day] = new Set(items.map(r => r.habit_id));
  }));
}

/** Toggle completion — POST atau DELETE */
async function toggleCompletion(habitId, date) {
  const done = completedFor(date);
  if (done.has(habitId)) {
    // Batalkan
    await apiFetch(`/completions?habit_id=${habitId}&date=${date}`, { method: 'DELETE' });
    done.delete(habitId);
  } else {
    // Tandai selesai
    await apiFetch('/completions', {
      method: 'POST',
      body: JSON.stringify({ habit_id: habitId, date })
    });
    done.add(habitId);
  }
  state.history[date] = done;
}

// ─── Render functions ─────────────────────────────────────────────────────────
function renderStats() {
  const done   = completedFor(todayKey);
  const habitIds = new Set(state.habits.map(h => h.id));
  const completedCount = [...done].filter(id => habitIds.has(id)).length;
  const total   = state.habits.length;
  const percent = total ? Math.round(completedCount / total * 100) : 0;

  document.querySelector('#progressNumber').textContent  = `${completedCount}/${total}`;
  document.querySelector('#progressPercent').textContent = `${percent}%`;
  document.querySelector('#progressTrack').setAttribute('aria-valuenow', String(percent));
  document.querySelector('#progressTrack').setAttribute('aria-valuetext', `${completedCount} dari ${total} kebiasaan selesai`);
  document.querySelector('#progressBar').style.width = `${percent}%`;
  document.querySelector('#progressCaption').textContent = total
    ? completedCount === total ? 'Semua kebiasaan hari ini selesai' : `${total - completedCount} kebiasaan menunggu diselesaikan`
    : 'Tambahkan kebiasaan untuk memulai';

  document.querySelector('#weekBlocks').innerHTML = datesForWeek().map(date => {
    const key   = dateKey(date);
    const count = completedFor(key).size;
    const day   = weekDayShort.format(date).replace('.', '');
    const label = `${weekDayLong.format(date)}, ${date.getDate()} ${new Intl.DateTimeFormat('id-ID', { month: 'long' }).format(date)}: ${count} kebiasaan selesai`;
    return `<span class="week-block${count ? ' is-active' : ''}" role="listitem" aria-label="${escapeHTML(label)}">
      <span class="week-block-bar" aria-hidden="true"></span>
      <span class="week-block-day" aria-hidden="true">${escapeHTML(day)}</span>
    </span>`;
  }).join('');

  habitCountEl.textContent = `${total} kebiasaan`;
  document.querySelector('#habitSummary').textContent = total
    ? 'Kebiasaan dikelompokkan berdasarkan waktu.'
    : 'Daftar rutinitas untuk hari ini.';
}

function renderHabits() {
  const done = completedFor(todayKey);
  const visibleHabits = state.habits.filter(h => {
    if (selectedFilter.value === 'pending')   return !done.has(h.id);
    if (selectedFilter.value === 'completed') return done.has(h.id);
    return true;
  });

  const scheduledHabits = visibleHabits.filter(h => minutesFor(h.reminder_time) !== null);
  const dayparts = [
    { label: 'Fleksibel', flexible: true, habits: visibleHabits.filter(h => minutesFor(h.reminder_time) === null) },
    { label: 'Pagi',   habits: scheduledHabits.filter(h => minutesFor(h.reminder_time) < 12 * 60) },
    { label: 'Siang',  habits: scheduledHabits.filter(h => minutesFor(h.reminder_time) >= 12 * 60 && minutesFor(h.reminder_time) < 18 * 60) },
    { label: 'Malam',  habits: scheduledHabits.filter(h => minutesFor(h.reminder_time) >= 18 * 60) }
  ];

  habitListEl.innerHTML = dayparts.filter(g => g.habits.length).map(group => {
    const habits = group.habits.slice().sort((a, b) => (minutesFor(a.reminder_time) ?? -1) - (minutesFor(b.reminder_time) ?? -1));
    const rows = habits.map(habit => {
      const isComplete = done.has(habit.id);
      const name     = escapeHTML(habit.name);
      const category = escapeHTML(habit.category || 'Lainnya');
      const id       = habit.id;
      return `<article class="habit-row${isComplete ? ' is-complete' : ''}${group.flexible ? ' is-flexible' : ''}" data-habit-id="${id}">
        <button class="habit-check" type="button" data-action="toggle"
          aria-label="${isComplete ? 'Tandai kebiasaan ' + name + ' belum selesai' : 'Tandai kebiasaan ' + name + ' selesai'}"
          aria-pressed="${isComplete}">
          <svg viewBox="0 0 16 16" aria-hidden="true"><path d="m3.5 8 3 3 6-6"/></svg>
        </button>
        <span class="habit-copy"><strong>${name}</strong><span>${category}</span></span>
        <time class="habit-time">${escapeHTML(formatTime(habit.reminder_time))}</time>
        <button class="delete-habit" type="button" data-action="delete" aria-label="Hapus kebiasaan ${name}">Hapus</button>
      </article>`;
    }).join('');
    return `<section class="timeline-group" aria-label="${group.label}">
      <h3>${group.label}</h3>
      <div class="timeline-entries">${rows}</div>
    </section>`;
  }).join('');

  const emptyState = document.querySelector('#emptyState');
  emptyState.hidden = visibleHabits.length > 0;
  if (!state.habits.length) {
    document.querySelector('#emptyTitle').textContent = 'Belum ada kebiasaan';
    document.querySelector('#emptyDescription').textContent = 'Tambahkan rutinitas pertama untuk mengisi daftar ini.';
  } else {
    document.querySelector('#emptyTitle').textContent = 'Tidak ada kebiasaan di sini';
    document.querySelector('#emptyDescription').textContent = 'Coba filter lain untuk melihat daftar kebiasaan.';
  }
  document.querySelector('#emptyAddBtn').hidden = state.habits.length > 0;
  document.querySelector('#listFooter').textContent = state.habits.length
    ? 'Perubahan tersimpan di server'
    : 'Daftar kebiasaanmu masih kosong';
}

function renderCalendar() {
  const weekStart = new Date(selectedDate.getFullYear(), selectedDate.getMonth(), selectedDate.getDate());
  weekStart.setDate(weekStart.getDate() - (weekStart.getDay() + 6) % 7);
  const dates = Array.from({ length: 7 }, (_, i) => {
    const d = new Date(weekStart);
    d.setDate(weekStart.getDate() + i);
    return d;
  });
  const rangeFormat = new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short' });
  document.querySelector('#calendarWeek').textContent = `${rangeFormat.format(dates[0])} – ${rangeFormat.format(dates[6])}`;
  document.querySelector('#calendarDays').innerHTML = dates.map(date => {
    const key        = dateKey(date);
    const isSelected = key === dateKey(selectedDate);
    const isToday    = key === todayKey;
    const completions = completedFor(key).size;
    const dayLabel   = `${weekDayLong.format(date)}, ${date.getDate()} ${new Intl.DateTimeFormat('id-ID', { month: 'long', year: 'numeric' }).format(date)}`;
    const status     = completions ? `, ${completions} kebiasaan selesai` : ', belum ada kebiasaan selesai';
    return `<button type="button" class="calendar-day${isSelected ? ' selected' : ''}${isToday ? ' today' : ''}" data-date="${key}" aria-label="${escapeHTML(dayLabel + status)}" aria-pressed="${isSelected}">
      <span class="calendar-day-name" aria-hidden="true">${escapeHTML(weekDayShort.format(date).replace('.', ''))}</span>
      <span class="calendar-day-number">${date.getDate()}</span>
      ${completions ? '<span class="calendar-dot" aria-hidden="true"></span>' : ''}
    </button>`;
  }).join('');
  const selectedCount = completedFor(dateKey(selectedDate)).size;
  document.querySelector('#calendarSelected').innerHTML = `<strong>${escapeHTML(shortDate.format(selectedDate))}</strong> · ${selectedCount} kebiasaan selesai`;
}

function renderInsight() {
  const week    = datesForWeek();
  const counts  = week.map(d => completedFor(dateKey(d)).size);
  const peak    = Math.max(...counts);
  const dayNames = week.map(d => weekDayShort.format(d).replace('.', ''));
  const activeIndex = counts.findIndex(c => c === peak && c > 0);
  document.querySelector('#insightCopy').textContent = peak
    ? `Aktivitas terbanyak tercatat pada ${weekDayLong.format(week[activeIndex])}.`
    : 'Selesaikan kebiasaan untuk mulai melihat ritmemu.';
  document.querySelector('#barChart').innerHTML = counts.map((count, i) => {
    const height = peak ? Math.max(8, Math.round(count / peak * 100)) : 5;
    return `<span class="bar-column${count === peak && count > 0 ? ' active' : ''}" aria-hidden="true"><span style="height:${height}%"></span></span>`;
  }).join('');
  document.querySelector('#chartLabels').innerHTML = dayNames.map(d => `<span>${escapeHTML(d)}</span>`).join('');
  document.querySelector('#barChart').setAttribute('aria-label', `Aktivitas tujuh hari terakhir: ${counts.join(', ')} kebiasaan selesai per hari`);
}

function renderHeader() {
  const hour = today.getHours();
  const greeting = hour < 11 ? 'Selamat pagi' : hour < 15 ? 'Selamat siang' : hour < 19 ? 'Selamat sore' : 'Selamat malam';
  document.querySelector('#pageTitle').textContent = greeting;
  document.querySelector('#welcomeDate').textContent = fullDate.format(today);
  document.querySelector('#topDate').textContent = fullDate.format(today);
  document.querySelector('#welcomeSubtitle').textContent = state.habits.length
    ? 'Tandai rutinitas saat selesai.'
    : 'Tambahkan rutinitas yang ingin kamu bangun.';
}

function render() {
  renderHeader();
  renderStats();
  renderHabits();
  renderCalendar();
  renderInsight();
}

// ─── Event: Toggle & Delete habit ────────────────────────────────────────────
habitListEl.addEventListener('click', async event => {
  const button = event.target.closest('button[data-action]');
  if (!button) return;
  const row     = button.closest('[data-habit-id]');
  const habitId = Number(row?.dataset.habitId);
  const habit   = state.habits.find(h => h.id === habitId);
  if (!habit) return;

  if (button.dataset.action === 'toggle') {
    button.disabled = true;
    try {
      await toggleCompletion(habitId, todayKey);
      setSaveStatus(true);
      render();
      const done = completedFor(todayKey);
      announce(`${habit.name} ${done.has(habitId) ? 'ditandai selesai' : 'ditandai belum selesai'}.`);
    } catch (err) {
      setSaveStatus(false);
      announce('Gagal menyimpan perubahan. Coba lagi.');
    } finally {
      button.disabled = false;
    }
    return;
  }

  if (button.dataset.action === 'delete' && window.confirm(`Hapus kebiasaan "${habit.name}"?`)) {
    try {
      await apiFetch(`/habits?id=${habitId}`, { method: 'DELETE' });
      state.habits = state.habits.filter(h => h.id !== habitId);
      setSaveStatus(true);
      render();
      announce(`${habit.name} dihapus.`);
    } catch (err) {
      setSaveStatus(false);
      announce('Gagal menghapus kebiasaan. Coba lagi.');
    }
  }
});

// ─── Event: Filter tabs ───────────────────────────────────────────────────────
document.querySelectorAll('.filter').forEach(button => {
  button.addEventListener('click', () => {
    selectedFilter.value = button.dataset.filter;
    document.querySelectorAll('.filter').forEach(f => {
      const active = f === button;
      f.classList.toggle('active', active);
      f.setAttribute('aria-pressed', String(active));
    });
    renderHabits();
  });
});

// ─── Event: Tambah habit ──────────────────────────────────────────────────────
function openDialog() {
  modal.showModal();
  window.setTimeout(() => nameInput.focus(), 0);
}
document.querySelector('#addHabitBtn').addEventListener('click', openDialog);
document.querySelector('#emptyAddBtn').addEventListener('click', openDialog);
document.querySelector('#closeDialog').addEventListener('click', () => modal.close());
document.querySelector('#cancelDialog').addEventListener('click', () => modal.close());
modal.addEventListener('click', event => { if (event.target === modal) modal.close(); });

habitForm.addEventListener('submit', async event => {
  event.preventDefault();
  const name = nameInput.value.trim();
  if (!name) {
    nameInput.setCustomValidity('Tulis nama kebiasaan terlebih dahulu.');
    nameInput.reportValidity();
    nameInput.addEventListener('input', () => nameInput.setCustomValidity(''), { once: true });
    return;
  }

  const submitBtn = habitForm.querySelector('button[type="submit"]');
  submitBtn.disabled = true;

  try {
    const newHabit = await apiFetch('/habits', {
      method: 'POST',
      body: JSON.stringify({
        name,
        category: document.querySelector('#newHabitCategory').value,
        time:     document.querySelector('#newHabitTime').value
      })
    });
    state.habits.push(newHabit);
    setSaveStatus(true);
    selectedFilter.value = 'all';
    document.querySelectorAll('.filter').forEach(f => {
      const active = f.dataset.filter === 'all';
      f.classList.toggle('active', active);
      f.setAttribute('aria-pressed', String(active));
    });
    habitForm.reset();
    modal.close();
    render();
    announce(`${newHabit.name} ditambahkan ke kebiasaan.`);
  } catch (err) {
    setSaveStatus(false);
    document.querySelector('#formStatus').textContent = 'Gagal menyimpan. Coba lagi.';
  } finally {
    submitBtn.disabled = false;
  }
});

// ─── Event: Kalender ─────────────────────────────────────────────────────────
function changeWeek(offset) {
  selectedDate.setDate(selectedDate.getDate() + offset * 7);
  renderCalendar();
}
document.querySelector('#prevWeek').addEventListener('click', () => changeWeek(-1));
document.querySelector('#nextWeek').addEventListener('click', () => changeWeek(1));
document.querySelector('#calendarDays').addEventListener('click', event => {
  const button = event.target.closest('button[data-date]');
  if (!button) return;
  const [year, month, day] = button.dataset.date.split('-').map(Number);
  selectedDate.setFullYear(year, month - 1, day);
  renderCalendar();
});

// ─── Navigasi hash ────────────────────────────────────────────────────────────
function setActiveNavigation() {
  const hash = window.location.hash || '#dashboard';
  document.querySelectorAll('.nav-item, .mobile-nav-item').forEach(link => {
    const active = link.getAttribute('href') === hash;
    link.classList.toggle('active', active);
    if (active) link.setAttribute('aria-current', 'page');
    else link.removeAttribute('aria-current');
  });
}
window.addEventListener('hashchange', setActiveNavigation);

// ─── Bootstrap ───────────────────────────────────────────────────────────────
async function init() {
  renderHeader(); // tampilkan header dulu sebelum data masuk

  try {
    await Promise.all([loadHabits(), loadCompletions()]);
    render();
    setActiveNavigation();
  } catch (err) {
    console.error('Gagal memuat data dari server:', err);
    appStatus.textContent = 'Gagal memuat data. Pastikan server berjalan.';
    renderHeader();
  }
}

init();
