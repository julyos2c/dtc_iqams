

import Alpine from 'alpinejs';
import { startLiveNotifications } from './live-notifications';
import { userManagementSearch } from './user-management-search';
import { offlineSync } from './offline-sync';

Alpine.data('userManagementSearch', userManagementSearch);
Alpine.data('offlineSync', offlineSync);

Alpine.data('leaveTypeSelect', () => ({
    open: false,
    labels: { vacation: 'Vacation Leave', sick: 'Sick Leave', emergency: 'Emergency Leave', other: 'Other Leave' },
    select(value) {
        this.$refs.native.value = value;
        this.$refs.native.dispatchEvent(new Event('change', { bubbles: true }));
        this.open = false;
    },
}));

Alpine.data('leaveDatePicker', ({ id, initial }) => {
    const parsed = initial ? new Date(`${initial}T12:00:00`) : new Date();
    return {
        id,
        value: initial || '',
        open: false,
        viewYear: parsed.getFullYear(),
        viewMonth: parsed.getMonth(),
        weekdays: ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'],
        get monthLabel() {
            return new Date(this.viewYear, this.viewMonth, 1).toLocaleDateString(undefined, { month: 'long', year: 'numeric' });
        },
        get displayValue() {
            if (!this.value) return '';
            const date = new Date(`${this.value}T12:00:00`);
            return Number.isNaN(date.getTime()) ? '' : date.toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' });
        },
        get calendarDays() {
            const first = new Date(this.viewYear, this.viewMonth, 1);
            const start = new Date(this.viewYear, this.viewMonth, 1 - first.getDay());
            return Array.from({ length: 42 }, (_, index) => {
                const date = new Date(start.getFullYear(), start.getMonth(), start.getDate() + index);
                const year = date.getFullYear();
                const month = String(date.getMonth() + 1).padStart(2, '0');
                const day = String(date.getDate()).padStart(2, '0');
                return {
                    key: `${year}-${month}-${day}`,
                    iso: `${year}-${month}-${day}`,
                    number: date.getDate(),
                    currentMonth: date.getMonth() === this.viewMonth,
                };
            });
        },
        toggle() {
            if (!this.open && this.value) {
                const date = new Date(`${this.value}T12:00:00`);
                if (!Number.isNaN(date.getTime())) {
                    this.viewYear = date.getFullYear();
                    this.viewMonth = date.getMonth();
                }
            }
            this.open = !this.open;
        },
        moveMonth(amount) {
            const date = new Date(this.viewYear, this.viewMonth + amount, 1);
            this.viewYear = date.getFullYear();
            this.viewMonth = date.getMonth();
        },
        choose(day) {
            if (!day.currentMonth) return;
            this.value = day.iso;
            this.open = false;
        },
        chooseToday() {
            const today = new Date();
            this.viewYear = today.getFullYear();
            this.viewMonth = today.getMonth();
            this.value = `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}-${String(today.getDate()).padStart(2, '0')}`;
            this.open = false;
        },
    };
});

Alpine.data('existingStudentSearch', (searchUrl, addUrl) => ({
    query: '', results: [], searched: false, loading: false, loadingMore: false, error: '', total: 0, page: 0, hasMore: false, adding: null, controller: null, sequence: 0, activeQuery: '',
    initials(name) { return name.trim().split(/\s+/).slice(0, 2).map(part => Array.from(part)[0] || '').join('').toLocaleUpperCase(); },
    async search() {
        this.controller?.abort(); this.sequence++; this.results = []; this.searched = false; this.hasMore = false; this.loading = false; this.loadingMore = false; this.error = ''; this.activeQuery = this.query.trim();
        if (!this.activeQuery) return;
        if (this.activeQuery.length < 2) { this.error = 'Enter at least two characters.'; return; }
        await this.fetchPage(1);
    },
    async loadMore() { if (!this.loadingMore && this.hasMore) await this.fetchPage(this.page + 1); },
    async fetchPage(page) {
        const sequence = this.sequence; const controller = new AbortController(); this.controller = controller;
        if (page === 1) this.loading = true; else this.loadingMore = true;
        try {
            const url = new URL(searchUrl, window.location.origin); url.searchParams.set('q', this.activeQuery); url.searchParams.set('page', page);
            const response = await fetch(url, { headers: { Accept: 'application/json' }, signal: controller.signal });
            if (!response.ok) throw new Error(); const data = await response.json(); if (sequence !== this.sequence) return;
            this.results = page === 1 ? data.students : [...this.results, ...data.students]; this.page = data.page; this.total = data.total; this.hasMore = data.has_more; this.searched = true;
        } catch (error) { if (error.name !== 'AbortError' && sequence === this.sequence) this.error = 'Unable to search students. Please try again.'; }
        finally { if (sequence === this.sequence) { this.loading = false; this.loadingMore = false; } }
    },
    async add(student) {
        if (this.adding !== null || student.status !== 'available') return; this.adding = student.id; this.error = '';
        const csrfToken = this.$el.querySelector('[name=_token]')?.value || document.querySelector('meta[name="csrf-token"]')?.content;
        if (!csrfToken) { this.error = 'Unable to add student. Reload the page and try again.'; this.adding = null; return; }
        const body = new FormData(); body.set('_token', csrfToken); body.set('student_id', student.id);
        try {
            const response = await fetch(addUrl, { method: 'POST', body, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            const data = await response.json(); if (!response.ok) throw new Error(data.message || 'Unable to add student. Please try again.');
            student.status = 'draft'; student.status_label = 'Added'; student.reason = 'Already added as draft.';
            window.dispatchEvent(new CustomEvent('toast', { detail: { type: 'success', message: 'Student added as draft.' } }));
            try {
                const refresh = await fetch(window.location.href, { headers: { 'X-Requested-With': 'XMLHttpRequest' } }); if (!refresh.ok) throw new Error();
                const doc = new DOMParser().parseFromString(await refresh.text(), 'text/html'); const next = doc.querySelector('[data-roster-list]'); const current = document.querySelector('[data-roster-list]'); if (!next || !current) throw new Error();
                const root = document.querySelector('[data-subject-roster]'); const state = Alpine.$data(root); state.rows = JSON.parse(next.dataset.rosterRows); state.selected = []; state.page = Math.min(state.page, state.pages);
                Alpine.destroyTree(current); current.replaceWith(next); Alpine.initTree(next);
                const counts = doc.querySelectorAll('[data-roster-count]'); document.querySelectorAll('[data-roster-count]').forEach((node, index) => { if (counts[index]) node.textContent = counts[index].textContent; });
            } catch { window.dispatchEvent(new CustomEvent('toast', { detail: { type: 'warning', message: 'Student added, but the roster could not be refreshed. Reload the page.' } })); }
        } catch (error) { this.error = error.message || 'Unable to add student. Please try again.'; }
        finally { this.adding = null; }
    },
    destroy() { this.controller?.abort(); },
}));

Alpine.data('copyStudentsDialog', (previewUrl, copyUrl) => ({
    source: '', students: [], selected: [], search: '', loading: false, submitting: false, error: '', controller: null, sequence: 0,
    get filtered() { const q = this.search.trim().toLocaleLowerCase(); return this.students.filter(student => (student.name + ' ' + student.number).toLocaleLowerCase().includes(q)); },
    get allSelected() { return this.students.length > 0 && this.selected.length === this.students.length; },
    initials(name) { return name.trim().split(/\s+/).slice(0, 2).map(part => Array.from(part)[0] || '').join('').toLocaleUpperCase(); },
    toggleAll(checked) { this.selected = checked ? this.students.map(student => student.key) : []; },
    async load() {
        this.controller?.abort(); const sequence = ++this.sequence;
        this.students = []; this.selected = []; this.search = ''; this.error = '';
        if (!this.source) { this.loading = false; return; }
        const controller = new AbortController(); this.controller = controller; this.loading = true;
        try {
            const url = new URL(previewUrl, window.location.origin); url.searchParams.set('copy_from', this.source);
            const response = await fetch(url, { headers: { Accept: 'application/json' }, signal: controller.signal });
            if (!response.ok) throw new Error();
            const data = await response.json(); if (sequence === this.sequence) this.students = data.students;
        } catch (error) { if (error.name !== 'AbortError' && sequence === this.sequence) this.error = 'Unable to load students. Please try again.'; }
        finally { if (sequence === this.sequence) this.loading = false; }
    },
    async submit(form) {
        if (this.submitting || !this.selected.length) return;
        this.submitting = true; this.error = '';
        const body = new FormData(); body.set('_token', form.querySelector('[name=_token]').value); body.set('copy_from', this.source);
        this.selected.forEach(key => body.append('students[]', key));
        try {
            const response = await fetch(copyUrl, { method: 'POST', body, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            const data = await response.json();
            if (!response.ok) throw new Error(Object.values(data.errors || {}).flat()[0] || data.message || 'Unable to copy students. Please try again.');
            const message = data.count + ' students added as drafts.' + (data.skipped ? ' ' + data.skipped + ' no longer eligible and skipped.' : '');
            this.$el.closest('dialog').close();
            const updated = await fetch(window.location.href, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            if (!updated.ok) throw new Error('Students were copied, but the roster could not be refreshed. Reload the page.');
            const html = await updated.text(); const next = new DOMParser().parseFromString(html, 'text/html').querySelector('[data-subject-roster]');
            const current = document.querySelector('[data-subject-roster]');
            if (!next || !current) throw new Error('Students were copied, but the roster could not be refreshed. Reload the page.');
            Alpine.destroyTree(current); current.replaceWith(next); Alpine.initTree(next);
            window.dispatchEvent(new CustomEvent('toast', { detail: { type: 'success', message } }));
        } catch (error) {
            this.error = error.message || 'Unable to copy students. Please try again.';
            if (!this.$el.closest('dialog').open) window.dispatchEvent(new CustomEvent('toast', { detail: { type: 'error', message: this.error } }));
        } finally { this.submitting = false; }
    },
    destroy() { this.controller?.abort(); },
}));

Alpine.data('attendanceLookupSearch', ({ endpoint, selected, model = 'createUserId', label = 'people' }) => ({
    lookupValue: '', search: '', options: [], open: false, loading: false, searched: false, error: '', timer: null, controller: null, sequence: 0,
    init() { if (selected) this.load(selected); },
    destroy() { clearTimeout(this.timer); this.controller?.abort(); },
    reset() {
        clearTimeout(this.timer); this.controller?.abort(); this.sequence++;
        this.search = ''; this.options = []; this.open = false; this.loading = false; this.searched = false; this.error = '';
    },
    change() {
        this[model] = '';
        this.open = true;
        clearTimeout(this.timer); this.controller?.abort(); this.sequence++;
        this.options = []; this.loading = true; this.error = '';
        this.timer = setTimeout(() => this.load(), 250);
    },
    select(option) {
        this[model] = String(option.id);
        this.search = option.label;
        this.open = false;
    },
    async load(selectedId = null) {
        this.controller?.abort();
        const controller = new AbortController(); this.controller = controller;
        const sequence = ++this.sequence;
        const url = new URL(endpoint, window.location.href);
        if (this.search.trim()) url.searchParams.set('search', this.search.trim());
        if (selectedId) url.searchParams.append('selected[]', selectedId);
        this.loading = true; this.error = '';
        try {
            const response = await fetch(url, { signal: controller.signal, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            if (!response.ok) throw new Error('Lookup failed');
            const data = await response.json();
            if (sequence !== this.sequence) return;
            this.options = data.data || []; this.searched = true;
            if (selectedId) this.search = this.options.find(option => String(option.id) === String(selectedId))?.label || '';
        } catch (error) {
            if (sequence === this.sequence && error.name !== 'AbortError') this.error = `Unable to search ${label}. Please try again.`;
        } finally {
            if (sequence === this.sequence) this.loading = false;
        }
    },
}));
Alpine.data('attendanceLogSearch', () => ({
    timer: null, controller: null, sequence: 0, error: '', query: '',
    init() {
        this.query = this.$el.elements.search.value;
        this.pagination = event => {
            const link = event.target.closest('[data-attendance-pagination] a[href]');
            if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            if (this.timer) this.submit(); else this.load(link.href);
        };
        this.history = () => {
            const params = new URL(window.location.href).searchParams;
            for (const name of ['search', 'date', 'status']) this.$el.elements[name].value = params.get(name) || '';
            this.query = this.$el.elements.search.value;
            this.load(window.location.href, false);
        };
        document.addEventListener('click', this.pagination);
        window.addEventListener('popstate', this.history);
    },
    destroy() {
        clearTimeout(this.timer);
        this.controller?.abort();
        document.removeEventListener('click', this.pagination);
        window.removeEventListener('popstate', this.history);
    },
    schedule() {
        clearTimeout(this.timer);
        this.controller?.abort();
        this.sequence++;
        this.timer = setTimeout(() => this.submit(), 300);
    },
    submit() {
        clearTimeout(this.timer);
        this.timer = null;
        const url = new URL(this.$el.action);
        for (const [key, value] of new FormData(this.$el)) if (value.trim()) url.searchParams.set(key, value);
        this.load(url.href);
    },
    clear() {
        for (const name of ['search', 'date', 'status']) this.$el.elements[name].value = '';
        this.query = '';
        this.submit();
    },
    async load(url, updateHistory = true) {
        clearTimeout(this.timer);
        this.timer = null;
        this.controller?.abort();
        const sequence = ++this.sequence;
        this.controller = new AbortController();
        this.error = '';
        try {
            const response = await fetch(url, { signal: this.controller.signal, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' } });
            if (!response.ok || response.redirected) throw new Error('Search request failed');
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            if (sequence !== this.sequence) return;
            const selectors = ['[data-attendance-count]', '[data-attendance-table]', '[data-attendance-pagination]'];
            const current = selectors.map(selector => document.querySelector(selector));
            const next = selectors.map(selector => page.querySelector(selector));
            if (current.some(element => !element) || next.some(element => !element)) throw new Error('Invalid search response');
            current.forEach((element, index) => { element.innerHTML = next[index].innerHTML; });
            if (updateHistory) window.history.replaceState(window.history.state, '', url);
        } catch (error) {
            if (sequence === this.sequence && error.name !== 'AbortError') this.error = 'Unable to load results. Please try again.';
        }
    },
}));
import { installNavigationFeedback } from './navigation';
import { installPasswordVisibilityToggles } from './password-toggle';
import { createPollingTask } from './polling';
import { loadClassAttendance } from './class-attendance';
import { installReportExports } from './report-export';

window.createIqamsPollingTask = createPollingTask;

window.Alpine = Alpine;

installPasswordVisibilityToggles();
installReportExports(document, window);

let qrCodeModulePromise = null;

window.ensureIqamsQrCode = () => {
    if (window.QRCode && window.downloadIqamsIdCard && window.printIqamsIdCard) {
        return Promise.resolve();
    }

    qrCodeModulePromise ??= import('./qrcode');

    return qrCodeModulePromise;
};

Alpine.data('schoolEventsModal', (initialState = {}) => {
    const emptyForm = () => ({
        id: '',
        title: '',
        description: '',
        location: '',
        starts_at: '',
        ends_at: '',
        attendance_mode: 'cancelled',
        target_scope: 'school',
        section_ids: [],
        schedule_ids: [],
    });

    return {
        showModal: initialState.showModal ?? false,
        showDeleteModal: false,
        deleteEvent: { id: '', title: '' },
        form: initialState.form ?? emptyForm(),

        get editing() {
            return Boolean(this.form.id);
        },

        get formAction() {
            return this.editing
                ? `${initialState.baseUrl}/${this.form.id}`
                : initialState.storeUrl;
        },

        openCreate() {
            this.form = emptyForm();
            this.showModal = true;
            this.focusTitle();
        },

        openEdit(event) {
            this.form = { ...emptyForm(), ...event };
            this.showModal = true;
            this.focusTitle();
        },

        closeModal() {
            this.showModal = false;
        },

        openDelete(event) {
            this.deleteEvent = event;
            this.showDeleteModal = true;
        },

        closeDeleteModal() {
            this.showDeleteModal = false;
            this.deleteEvent = { id: '', title: '' };
        },

        focusTitle() {
            this.$nextTick(() => this.$root.querySelector('[name="title"]')?.focus());
        },
    };
});

Alpine.data('schoolEventSelect', (options = []) => ({
    options,
    open: false,
    direction: 'down',
    menuStyle: '',
    resizeHandler: null,
    scrollHandler: null,

    toggle() {
        this.open = !this.open;
        if (this.open) this.$nextTick(() => this.positionMenu());
    },

    choose(value) {
        this.$refs.select.value = value;
        this.$refs.select.dispatchEvent(new Event('input', { bubbles: true }));
        this.$refs.select.dispatchEvent(new Event('change', { bubbles: true }));
        this.open = false;
    },

    positionMenu() {
        const rect = this.$refs.button.getBoundingClientRect();
        const itemHeight = 40;
        const menuHeight = Math.min(this.options.length * itemHeight, 240);
        const spaceBelow = window.innerHeight - rect.bottom - 8;
        this.direction = spaceBelow < menuHeight && rect.top - 8 >= menuHeight ? 'up' : 'down';
        const top = this.direction === 'up' ? rect.top - menuHeight : rect.bottom;
        this.menuStyle = `top:${Math.max(8, top)}px;left:${rect.left}px;width:${rect.width}px;max-height:${Math.min(menuHeight, window.innerHeight - 16)}px`;
    },

    init() {
        this.$watch('open', (open) => {
            if (open) this.$nextTick(() => this.positionMenu());
        });
        this.resizeHandler = () => this.open && this.positionMenu();
        this.scrollHandler = () => this.open && this.positionMenu();
        window.addEventListener('resize', this.resizeHandler);
        window.addEventListener('scroll', this.scrollHandler, true);
    },

    destroy() {
        window.removeEventListener('resize', this.resizeHandler);
        window.removeEventListener('scroll', this.scrollHandler, true);
    },
}));

Alpine.data('toastNotifications', (initialNotifications = []) => ({
    toasts: [],
    nextId: 1,

    init() {
        initialNotifications.forEach((notification) => this.add(notification));
    },

    add(notification) {
        const message = typeof notification === 'string' ? notification : notification?.message;

        if (!message) return;

        const type = notification?.type || 'success';
        const defaultTitle = { success: 'Success', error: 'Error', warning: 'Warning', info: 'Information' }[type] || 'Success';

        const toast = {
            id: this.nextId++,
            type,
            title: notification?.title || defaultTitle,
            message,
            visible: true,
        };

        this.toasts.push(toast);
        window.setTimeout(() => this.dismiss(toast.id), 2500);
    },

    dismiss(id) {
        const toast = this.toasts.find((item) => item.id === id);
        if (!toast) return;

        toast.visible = false;
        window.setTimeout(() => {
            this.toasts = this.toasts.filter((item) => item.id !== id);
        }, 300);
    },
}));


Alpine.data('lookupField', (initialState = {}) => ({
    endpoint: initialState.endpoint,
    search: '',
    selectedId: initialState.selected ? String(initialState.selected) : '',
    selectedLabel: initialState.selectedLabel || 'Selected option',
    options: initialState.selected
        ? [{ id: String(initialState.selected), label: initialState.selectedLabel || 'Selected option' }]
        : [],
    loading: false,
    searched: false,
    controller: null,
    requestId: 0,

    async load(selectedOverride = null) {
        this.controller?.abort();
        this.controller = new AbortController();
        const requestId = ++this.requestId;
        const url = new URL(this.endpoint, window.location.href);
        const selected = selectedOverride || this.$refs.select?.value;
        const selectedOption = selected
            ? this.options.find((option) => String(option.id) === String(selected))
            : null;

        if (selected) this.selectedId = String(selected);

        if (this.search.trim() !== '') {
            url.searchParams.set('search', this.search.trim());
        }
        if (selected) {
            url.searchParams.append('selected[]', selected);
        }

        this.loading = true;
        try {
            const response = await fetch(url, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                signal: this.controller.signal,
            });
            if (!response.ok) throw new Error('Lookup failed');

            const data = await response.json();
            if (requestId === this.requestId) {
                const options = data.data || [];
                if (this.selectedId && !options.some((option) => String(option.id) === this.selectedId)) {
                    options.unshift(selectedOption || { id: this.selectedId, label: this.selectedLabel });
                }
                this.options = options;
                this.searched = true;
            }
        } catch (error) {
            if (error.name !== 'AbortError' && requestId === this.requestId) {
                // Keep the last valid options available when a lookup fails.
                this.searched = true;
            }
        } finally {
            if (requestId === this.requestId) {
                this.loading = false;
            }
        }
    },
}));

Alpine.data('instructorWorkspace', () => ({
    refreshTimer: null,
    poller: null,

    init() {
        this.poller = createPollingTask((signal) => this.refresh(signal));
        this.poller.start();
    },

    destroy() {
        this.poller?.stop();
    },

    async refresh(signal) {
        const endpoint = this.$root.dataset.realtimeUrl;
        if (!endpoint) return;

        try {
            const response = await fetch(endpoint, { headers: { Accept: 'application/json' }, cache: 'no-store', signal });
            if (!response.ok) return;

            const data = await response.json();
            const day = data.today;
            const statusBadge = this.$root.querySelector('[data-instructor-status]');
            if (statusBadge) statusBadge.textContent = day.summary_status || day.status;
            const next = this.$root.querySelector('[data-instructor-next]');
            if (next) next.textContent = day.next_period?.replaceAll('_', ' ').replace(/\b\w/g, char => char.toUpperCase()) ?? 'Complete';
            const progressCount = this.$root.querySelector('[data-instructor-progress-count]');
            if (progressCount) progressCount.textContent = `${day.completed_periods} of 4 completed`;
            const progressPercent = this.$root.querySelector('[data-instructor-progress-percent]');
            if (progressPercent) progressPercent.textContent = `${day.progress_percentage}%`;
            const progressTrack = this.$root.querySelector('[data-instructor-progress-track]');
            if (progressTrack) progressTrack.setAttribute('aria-valuenow', day.progress_percentage);
            const progressBar = this.$root.querySelector('[data-instructor-progress-bar]');
            if (progressBar) progressBar.style.width = `${day.progress_percentage}%`;

            Object.entries(day.events).forEach(([key, event]) => {
                const time = this.$root.querySelector(`#event-${key}`);
                const status = this.$root.querySelector(`#event-${key}-status`);
                const detail = this.$root.querySelector(`#detail-${key}`);
                if (time) time.textContent = event?.time ?? 'Not Recorded';
                if (status) status.textContent = event?.punctuality ?? 'Not Recorded';
                if (detail) detail.textContent = event?.detail ?? 'Not Yet Recorded';
                const milestone = this.$root.querySelector(`[data-instructor-milestone="${key}"]`);
                if (milestone) {
                    const icon = milestone.querySelector('[data-instructor-milestone-icon]');
                    const label = milestone.querySelector('[data-instructor-milestone-label]');
                    const punctuality = milestone.querySelector('[data-instructor-milestone-punctuality]');
                    if (punctuality) {
                        punctuality.textContent = event?.punctuality ?? 'Not yet recorded';
                        const isLateOrEarly = ['Late', 'Early Out'].includes(event?.punctuality);
                        punctuality.classList.toggle('text-rose-600', Boolean(event) && isLateOrEarly);
                        punctuality.classList.toggle('text-emerald-700', Boolean(event) && !isLateOrEarly);
                        punctuality.classList.toggle('text-gray-500', !event);
                    }
                    icon.textContent = event ? '✓' : '○';
                    icon.classList.toggle('bg-emerald-500', Boolean(event));
                    icon.classList.toggle('text-white', Boolean(event));
                    icon.classList.toggle('bg-gray-200', !event);
                    icon.classList.toggle('text-gray-500', !event);
                    label.classList.toggle('text-emerald-700', Boolean(event));
                    label.classList.toggle('text-gray-600', !event);
                }
            });

            const stats = {
                attendance: `${data.totals.percentage}%`,
                present: `${data.totals.presentDays} days`,
                absent: `${data.totals.absentDays} days`,
                hours: `${Math.floor(data.totals.totalMinutes / 60)}h ${data.totals.totalMinutes % 60}m`,
                late: `${data.totals.lateCount} days`,
                early: `${data.totals.earlyOutCount} days`,
                incomplete: `${data.totals.incompleteCount} days`,
                in_progress: `${data.totals.inProgressCount} ${data.totals.inProgressCount === 1 ? 'day' : 'days'}`,
            };

            Object.entries(stats).forEach(([key, value]) => {
                const element = this.$root.querySelector(`[data-stat="${key}"]`);
                if (element) element.textContent = value;
            });
        } catch {
            // Keep the last rendered server state when polling is unavailable.
        }
    },
}));

Alpine.data('instructorIdCard', () => ({
    downloading: false,
    qrCode: null,

    init() {
        window.ensureIqamsQrCode().then(() => this.renderQrCode()).catch(() => {});
        this.loadQrCode();
    },

    renderQrCode() {
        const target = this.$root.querySelector('[data-instructor-id-card-qr]');
        if (!target) return;

        if (!this.qrCode) {
            target.textContent = 'No QR code assigned';
            return;
        }

        if (!window.QRCode) return;

        target.replaceChildren();
        new window.QRCode(target, {
            text: this.qrCode,
            width: 160,
            height: 160,
            colorDark: '#0f172a',
            colorLight: '#ffffff',
        });
    },

    async loadQrCode() {
        const endpoint = this.$root.dataset.idCardUrl;
        if (!endpoint) return;

        try {
            const response = await fetch(endpoint, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                cache: 'no-store',
            });
            if (!response.ok) return;
            this.qrCode = (await response.json()).qr_code || null;
            this.renderQrCode();
        } catch {
            // Leave the unavailable-code message visible when the endpoint cannot be reached.
        }
    },

    async downloadIdCard() {
        if (this.downloading) return;
        this.downloading = true;

        try {
            await window.ensureIqamsQrCode();
            await window.downloadIqamsIdCard(this.$root.dataset.idCardUrl);
        } catch (error) {
            window.alert(error.message || 'The ID card could not be downloaded.');
        } finally {
            this.downloading = false;
        }
    },
}));

const pollingWorkspace = (render) => ({
    refreshTimer: null,
    poller: null,
    requestInFlight: false,

    init() {
        this.poller = createPollingTask((signal) => this.refresh(signal));
        this.poller.start();
    },

    destroy() {
        this.poller?.stop();
        this.refreshTimer = null;
    },

    async refresh(signal) {
        if (this.requestInFlight || !this.$root.dataset.realtimeUrl) return;
        this.requestInFlight = true;
        try {
            const response = await fetch(this.$root.dataset.realtimeUrl, { headers: { Accept: 'application/json' }, cache: 'no-store', signal });
            if (response.ok) render(this.$root, await response.json());
        } catch {
            // Preserve the last rendered state while the endpoint is unavailable.
        } finally {
            this.requestInFlight = false;
        }
    },
});

Alpine.data('staffWorkspace', () => ({
    ...pollingWorkspace((root, data) => {
        root.querySelector('[data-staff-status]').textContent = data.today.summary_status || data.today.status;
        root.querySelector('[data-staff-next]').textContent = data.today.next_period?.replaceAll('_', ' ').replace(/\b\w/g, char => char.toUpperCase()) ?? 'Complete';
        root.querySelector('[data-staff-progress-count]').textContent = `${data.today.completed_periods} of 4 completed`;
        root.querySelector('[data-staff-progress-percent]').textContent = `${data.today.progress_percentage}%`;
        const progressTrack = root.querySelector('[data-staff-progress-track]');
        progressTrack.setAttribute('aria-valuenow', data.today.progress_percentage);
        root.querySelector('[data-staff-progress-bar]').style.width = `${data.today.progress_percentage}%`;
        Object.entries(data.today.events).forEach(([period, event]) => {
            const milestone = root.querySelector(`[data-staff-milestone="${period}"]`);
            const icon = milestone.querySelector('[data-staff-milestone-icon]');
            const label = milestone.querySelector('[data-staff-milestone-label]');
            const punctuality = milestone.querySelector('[data-staff-milestone-punctuality]');
            punctuality.textContent = event?.punctuality ?? '';
            const isLateOrEarly = ['Late', 'Early Out'].includes(event?.punctuality);
            punctuality.classList.toggle('text-rose-600', Boolean(event) && isLateOrEarly);
            punctuality.classList.toggle('text-emerald-700', Boolean(event) && !isLateOrEarly);
            punctuality.classList.toggle('text-gray-500', !event);
            icon.textContent = event ? '✓' : '○';
            icon.classList.toggle('bg-emerald-500', Boolean(event));
            icon.classList.toggle('text-white', Boolean(event));
            icon.classList.toggle('bg-gray-200', !event);
            icon.classList.toggle('text-gray-500', !event);
            label.classList.toggle('text-emerald-700', Boolean(event));
            label.classList.toggle('text-gray-600', !event);
        });
        Object.entries(data.totals).forEach(([key, value]) => {
            const element = root.querySelector(`[data-staff-stat="${key}"]`);
            if (element) element.textContent = key === 'percentage' ? `${value}%` : value;
        });
        const recent = root.querySelector('[data-staff-recent]');
        recent.replaceChildren(...data.recent.map(log => {
            const article = document.createElement('article');
            article.className = 'flex items-center gap-4 px-5 py-4';
            const body = document.createElement('div');
            body.className = 'min-w-0 flex-1';
            const label = document.createElement('p'); label.className = 'text-sm font-semibold text-gray-800'; label.textContent = log.label;
            const date = document.createElement('p'); date.className = 'text-xs text-gray-500'; date.textContent = log.date;
            const detail = document.createElement('div'); detail.className = 'text-right';
            const time = document.createElement('p'); time.className = 'whitespace-nowrap text-sm font-semibold tabular-nums text-gray-800'; time.textContent = log.time;
            const status = document.createElement('p'); status.className = 'text-xs capitalize text-gray-500'; status.textContent = log.status;
            body.append(label, date); detail.append(time, status); article.append(body, detail); return article;
        }));
    }),
    qrCode: null,

    init() {
        this.poller = createPollingTask((signal) => this.refresh(signal));
        this.poller.start();
        window.ensureIqamsQrCode().then(() => this.renderQrCode()).catch(() => {});
        this.loadQrCode();
    },

    destroy() {
        this.poller?.stop();
        this.refreshTimer = null;
    },

    renderQrCode() {
        const target = this.$root.querySelector('#staff-qr');
        const value = this.qrCode;

        if (!target) return;
        if (!value) {
            target.textContent = 'No QR code assigned';
            return;
        }
        if (!window.QRCode) return;

        target.replaceChildren();
        new window.QRCode(target, {
            text: value,
            width: 160,
            height: 160,
            colorDark: '#0f172a',
            colorLight: '#ffffff',
        });
    },

    async loadQrCode() {
        const endpoint = this.$root.dataset.idCardUrl;
        if (!endpoint) return;

        try {
            const response = await fetch(endpoint, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                cache: 'no-store',
            });
            if (!response.ok) return;
            this.qrCode = (await response.json()).qr_code || null;
            this.renderQrCode();
        } catch {
            // Keep the placeholder when the private ID-card endpoint is unavailable.
        }
    },
}));

Alpine.data('studentWorkspace', () => pollingWorkspace((root, data) => {
    ['present', 'late', 'absent', 'excused'].forEach((status) => {
        const element = root.querySelector(`[data-student-stat="${status}"]`);
        if (element) element.textContent = data.stats[status];
    });
    const percentage = root.querySelector('[data-student-stat="percentage"]');
    if (percentage && data.summary) percentage.textContent = `${Number(data.summary.percentage || 0).toFixed(1)}%`;
    const attended = root.querySelector('[data-student-stat="attended-count"]');
    if (attended && data.summary) attended.textContent = data.summary.attended;
    const tableBody = root.querySelector('[data-recent-attendance] tbody');
    if (tableBody) {
        const statusClasses = { present: 'bg-emerald-50 text-emerald-700 ring-emerald-200', late: 'bg-amber-50 text-amber-700 ring-amber-200', absent: 'bg-red-50 text-red-700 ring-red-200', excused: 'bg-sky-50 text-sky-700 ring-sky-200' };
        if (!data.recent.length) {
            const row = document.createElement('tr'); const cell = document.createElement('td'); cell.colSpan = 4; cell.className = 'px-4 py-12 text-center text-sm text-slate-500'; cell.textContent = 'No attendance records yet.'; row.append(cell); tableBody.replaceChildren(row); return;
        }
        tableBody.replaceChildren(...data.recent.map(log => {
            const row = document.createElement('tr'); row.className = 'border-b border-slate-100 text-sm last:border-0';
            const cell = (text, classes = 'px-4 py-3.5 text-slate-600') => { const element = document.createElement('td'); element.className = classes; element.textContent = text; return element; };
            row.append(cell(log.date, 'whitespace-nowrap px-4 py-3.5 text-slate-600'), cell(log.title, 'px-4 py-3.5 font-medium text-[#10294b]'));
            const statusCell = document.createElement('td'); statusCell.className = 'px-4 py-3.5'; const badge = document.createElement('span'); badge.className = `inline-flex items-center gap-1.5 rounded-full px-2 py-1 text-xs font-semibold capitalize ring-1 ring-inset ${statusClasses[log.status] || 'bg-slate-50 text-slate-600 ring-slate-200'}`; const dot = document.createElement('span'); dot.className = 'h-1.5 w-1.5 rounded-full bg-current opacity-70'; badge.append(dot, document.createTextNode(log.status || 'Unknown')); statusCell.append(badge); row.append(statusCell);
            row.append(cell(log.time || '—', 'whitespace-nowrap px-4 py-3.5 text-slate-600')); return row;
        }));
        return;
    }
    const detail = root.querySelector('[data-student-stat="detail"]');
    if (detail && data.summary) detail.textContent = `${data.summary.attended} attended of ${data.summary.scheduled} rated sessions · ${data.summary.excluded} excluded`;
    const section = [...root.querySelectorAll('section')].find(item => item.querySelector('h2')?.textContent.trim() === 'Recent attendance');
    const recent = section?.querySelector('.border.border-slate-200.bg-white');
    if (!recent) return;
    recent.replaceChildren(...data.recent.map(log => {
        const article = document.createElement('article'); article.className = 'border-b border-slate-100 px-4 py-4 last:border-0';
        const heading = document.createElement('p'); heading.className = 'text-xs font-bold text-teal-800'; heading.textContent = log.code;
        const title = document.createElement('p'); title.className = 'truncate text-sm font-medium text-slate-800'; title.textContent = log.title;
        const status = document.createElement('p'); status.className = 'mt-1 text-xs font-semibold uppercase text-slate-600'; status.textContent = log.status;
        const detail = document.createElement('p'); detail.className = 'mt-2 text-xs capitalize text-slate-500'; detail.textContent = log.status === 'absent' ? `${log.date} · No scan recorded` : `${log.date} · ${log.time} · ${log.type}`;
        article.append(heading, title, status, detail); return article;
    }));
}));

Alpine.data('attendanceOverview', (series) => ({
    series: series || {},
    period: 'semester',
    active: null,
    width: 760,
    observer: null,
    init() {
        this.$nextTick(() => {
            const svg = this.$refs.chart;
            const redraw = () => {
                const width = svg.clientWidth;
                if (!width) return;
                this.width = width;
                this.renderChart(svg);
            };
            this.observer = new ResizeObserver(redraw);
            this.observer.observe(svg);
            this.$watch('period', () => this.$nextTick(redraw));
            redraw();
        });
    },
    destroy() {
        this.observer?.disconnect();
    },
    renderChart(svg) {
        const grid = svg.querySelector('[data-chart-grid]');
        const line = svg.querySelector('[data-chart-line]');
        const pointsGroup = svg.querySelector('[data-chart-points]');
        if (!grid || !line || !pointsGroup) return;

        const ns = 'http://www.w3.org/2000/svg';
        grid.replaceChildren();
        pointsGroup.replaceChildren();
        [100, 75, 50, 25, 0].forEach((value) => {
            const guide = document.createElementNS(ns, 'line');
            guide.setAttribute('x1', '58'); guide.setAttribute('x2', this.width - 30);
            guide.setAttribute('y1', this.y(value)); guide.setAttribute('y2', this.y(value));
            guide.setAttribute('stroke', '#e8eef2');
            const label = document.createElementNS(ns, 'text');
            label.setAttribute('x', '47'); label.setAttribute('y', this.y(value) + 4);
            label.setAttribute('text-anchor', 'end'); label.setAttribute('fill', '#526987');
            label.setAttribute('font-size', '12'); label.textContent = `${value}%`;
            grid.append(guide, label);
        });
        line.setAttribute('points', this.linePoints);
        this.points.forEach((point, index) => {
            const group = document.createElementNS(ns, 'g');
            const circle = document.createElementNS(ns, 'circle');
            circle.setAttribute('cx', this.x(index)); circle.setAttribute('cy', this.y(point.percentage));
            circle.setAttribute('r', '5.5'); circle.setAttribute('fill', '#0f9f86');
            circle.setAttribute('stroke', 'white'); circle.setAttribute('stroke-width', '2');
            circle.classList.add('cursor-pointer');
            circle.addEventListener('mouseenter', () => { this.active = point; });
            circle.addEventListener('mouseleave', () => { this.active = null; });
            const title = document.createElementNS(ns, 'title');
            title.textContent = `${point.label}: ${this.format(point.percentage)}`;
            circle.append(title);
            const value = document.createElementNS(ns, 'text');
            value.setAttribute('x', this.x(index)); value.setAttribute('y', this.y(point.percentage) - 14);
            value.setAttribute('text-anchor', 'middle'); value.setAttribute('fill', '#087c6a');
            value.setAttribute('font-size', '13'); value.setAttribute('font-weight', '700');
            value.textContent = this.format(point.percentage);
            const label = document.createElementNS(ns, 'text');
            label.setAttribute('x', this.x(index)); label.setAttribute('y', '265');
            label.setAttribute('text-anchor', 'middle'); label.setAttribute('fill', '#334a68');
            label.setAttribute('font-size', '12'); label.textContent = point.label;
            const spacing = (this.width - 88) / Math.max(1, this.points.length - 1);
            const stride = Math.max(1, Math.ceil(60 / Math.max(1, spacing)));
            group.append(circle);
            if (index % stride === 0) group.append(value, label);
            pointsGroup.append(group);
        });
    },
    get points() {
        return (this.series[this.period] || []).filter((point) => Number(point.scheduled) > 0 && Number.isFinite(Number(point.percentage)));
    },
    get attended() { return this.points.reduce((sum, point) => sum + Number(point.attended), 0); },
    get scheduled() { return this.points.reduce((sum, point) => sum + Number(point.scheduled), 0); },
    get periodRate() { return this.scheduled ? this.format(this.attended / this.scheduled * 100) : '—'; },
    x(index) {
        return this.points.length > 1 ? 58 + (index * (this.width - 88) / (this.points.length - 1)) : (this.width + 28) / 2;
    },
    y(value) {
        return 24 + ((100 - Number(value || 0)) * 210 / 100);
    },
    get linePoints() {
        return this.points.map((point, index) => `${this.x(index)},${this.y(point.percentage)}`).join(' ');
    },
    get areaPoints() {
        if (!this.points.length) return '';
        return `${this.x(0)},234 ${this.linePoints} ${this.x(this.points.length - 1)},234`;
    },
    format(value) {
        return `${Number(value || 0).toFixed(2).replace(/\.00$/, '')}%`;
    },
    target: 75,
}));

Alpine.data('studentProfileQr', () => ({
    ready: false,
    message: 'Loading QR code…',
    qrCode: null,
    async init() {
        try {
            const response = await fetch(this.$root.dataset.qrUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' });
            if (!response.ok) throw new Error('No active QR code assigned');
            this.qrCode = (await response.json()).qr_code;
            const { default: QRCode } = await import('qrcode');
            await QRCode.toCanvas(this.$refs.qr, this.qrCode, { width: 640, margin: 4, errorCorrectionLevel: 'M', color: { dark: '#000000', light: '#ffffff' } });
            this.ready = true;
        } catch {
            this.message = 'No active QR code available. Contact the administrator.';
        }
    },
    async download() {
        try {
            const response = await fetch(this.$root.dataset.qrUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' });
            if (!response.ok || (await response.json()).qr_code !== this.qrCode) throw new Error();
            const link = document.createElement('a');
            link.download = `IQAMS-QR-${(this.$root.dataset.studentNumber || 'student').replace(/[^a-z0-9_-]/gi, '-')}.png`;
            link.href = this.$refs.qr.toDataURL('image/png');
            link.click();
        } catch {
            this.ready = false;
            this.message = 'QR code is no longer available. Refresh or contact the administrator.';
        }
    },
}));

Alpine.data('studentExcuseForm', () => ({
    date: '',
    days: [],
    reasonType: '',
    reasonOpen: false,
    reasonError: false,
    calendarOpen: false,
    viewYear: new Date().getFullYear(),
    viewMonth: new Date().getMonth(),
    init() {
        this.days = (this.$root.dataset.days || '').split(',').filter(Boolean);
        this.reasonType = this.$root.dataset.reasonType || '';
        const oldDate = this.$root.dataset.selectedDate;
        if (oldDate) {
            this.date = oldDate;
            const selected = new Date(`${oldDate}T12:00:00`);
            this.viewYear = selected.getFullYear();
            this.viewMonth = selected.getMonth();
        }
    },
    get day() {
        if (!this.date) return '';
        return ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'][new Date(`${this.date}T12:00:00`).getDay()];
    },
    get monthLabel() {
        return new Date(this.viewYear, this.viewMonth, 1).toLocaleDateString(undefined, { month: 'long', year: 'numeric' });
    },
    get calendarDays() {
        const firstWeekday = new Date(this.viewYear, this.viewMonth, 1).getDay();
        const count = new Date(this.viewYear, this.viewMonth + 1, 0).getDate();
        return [...Array(firstWeekday).fill(null), ...Array.from({ length: count }, (_, index) => index + 1)];
    },
    get today() {
        const now = new Date();
        return this.toIso(now.getFullYear(), now.getMonth(), now.getDate());
    },
    toIso(year, month, day) {
        return `${year}-${String(month + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
    },
    previousMonth() {
        if (this.viewMonth === 0) { this.viewMonth = 11; this.viewYear--; }
        else this.viewMonth--;
    },
    nextMonth() {
        if (this.viewMonth === 11) { this.viewMonth = 0; this.viewYear++; }
        else this.viewMonth++;
    },
    isDisabled(day) {
        return this.toIso(this.viewYear, this.viewMonth, day) < this.today;
    },
    chooseDate(day) {
        if (this.isDisabled(day)) return;
        this.date = this.toIso(this.viewYear, this.viewMonth, day);
        this.calendarOpen = false;
        this.$root.querySelectorAll('input[type=checkbox]').forEach(input => { input.checked = false; });
    },
    get reasonLabel() {
        return { illness: 'Illness', emergency: 'Emergency', other: 'Other' }[this.reasonType] || 'Select a reason';
    },
    chooseReason(value) {
        this.reasonType = value;
        this.reasonError = false;
        this.reasonOpen = false;
    },
    submitRequest(form) {
        if (!this.reasonType) {
            this.reasonError = true;
            this.$refs.reasonButton.focus();
            return;
        }
        this.reasonError = false;
        if (!form.reportValidity()) return;
        form.submit();
    },
}));

Alpine.data('classAttendanceBrowser', () => ({
    selectedGroup: null,
    selectedDay: null,
    selectedDate: '',
    availableDates: [],
    attendance: null,
    loading: false,
    error: '',
    today: '',
    endpoint: '',
    downloadEndpoint: '',
    attendanceRequest: null,

    init() {
        this.today = this.$root.dataset.today;
        this.endpoint = this.$root.dataset.attendanceEndpoint;
        this.downloadEndpoint = this.$root.dataset.downloadEndpoint;
    },

    get downloadUrl() {
        if (!this.selectedDay?.schedule_id || !this.selectedDate || !this.downloadEndpoint) return '';

        return `${this.downloadEndpoint.replace('__SCHEDULE__', this.selectedDay.schedule_id)}?date=${encodeURIComponent(this.selectedDate)}`;
    },

    get monthLabel() {
        return new Intl.DateTimeFormat('en-US', {
            month: 'long',
            year: 'numeric',
            timeZone: 'UTC',
        }).format(new Date(`${this.today}T00:00:00Z`));
    },

    openGroup(group) {
        this.selectedGroup = group;
        this.attendance = null;
        this.error = '';
        const todayName = new Intl.DateTimeFormat('en-US', {
            weekday: 'long',
            timeZone: 'UTC',
        }).format(new Date(`${this.today}T00:00:00Z`)).toLowerCase();
        this.selectDay(group.days.find((day) => day.name === todayName) || group.days[0]);
    },

    selectDay(day) {
        this.selectedDay = day;
        this.attendance = null;
        this.error = '';
        const base = new Date(`${this.today}T00:00:00Z`);
        const year = base.getUTCFullYear();
        const month = base.getUTCMonth();
        this.availableDates = [];

        for (let number = 1; number <= new Date(Date.UTC(year, month + 1, 0)).getUTCDate(); number++) {
            const candidate = new Date(Date.UTC(year, month, number));
            const name = new Intl.DateTimeFormat('en-US', {
                weekday: 'long',
                timeZone: 'UTC',
            }).format(candidate).toLowerCase();

            if (name === day.name) {
                this.availableDates.push({
                    value: candidate.toISOString().slice(0, 10),
                    shortDay: day.label.slice(0, 3),
                    dayNumber: number,
                });
            }
        }

        const defaultDate = [...this.availableDates].reverse().find((date) => date.value <= this.today)
            || this.availableDates[0];
        if (defaultDate) this.selectDate(defaultDate.value);
    },

    async selectDate(date) {
        await loadClassAttendance(this, date);
    },

    destroy() { this.attendanceRequest?.abort(); },

    statusClass(status) {
        return {
            present: 'bg-emerald-100 text-emerald-700',
            late: 'bg-orange-100 text-orange-700',
            absent: 'bg-rose-100 text-rose-700',
            excused: 'bg-violet-100 text-violet-700',
            pending: 'bg-amber-100 text-amber-700',
        }[status] || 'bg-slate-100 text-slate-600';
    },
}));

Alpine.start();
startLiveNotifications();

// Show shared sidebar scrollbars briefly while the user scrolls.
document.querySelectorAll('.app-sidebar-nav, .app-main-scroll').forEach((scrollArea) => {
    let scrollTimer;

    scrollArea.addEventListener('scroll', () => {
        scrollArea.classList.add('is-scrolling');
        window.clearTimeout(scrollTimer);
        scrollTimer = window.setTimeout(() => {
            scrollArea.classList.remove('is-scrolling');
        }, 800);
    }, { passive: true });
});

// Native page navigation rebuilds the sidebar, so keep the user's menu position
// when moving between pages instead of sending them back to the first item.
document.querySelectorAll('[data-sidebar-nav].app-sidebar-nav').forEach((nav) => {
    const scrollKey = 'iqams.sidebar.scrollTop.' + nav.getAttribute('aria-label');
    let visible = false;

    const observer = new ResizeObserver(() => {
        if (!nav.clientHeight) {
            visible = false;
            return;
        }
        if (visible) return;
        visible = true;

        try {
            nav.scrollTop = Number(sessionStorage.getItem(scrollKey)) || 0;
        } catch {
            // The active item can still be revealed when storage is unavailable.
        }

        const active = nav.querySelector('a[aria-current="page"]');
        if (!active) return;
        const menu = nav.getBoundingClientRect();
        const link = active.getBoundingClientRect();
        if (link.top < menu.top) nav.scrollTop += link.top - menu.top;
        else if (link.bottom > menu.bottom) nav.scrollTop += link.bottom - menu.bottom;
    });
    observer.observe(nav);

    const savePosition = () => {
        if (!nav.clientHeight) return;
        try {
            sessionStorage.setItem(scrollKey, String(nav.scrollTop));
        } catch {
            // Storage is optional.
        }
    };
    nav.addEventListener('scroll', savePosition, { passive: true });
    window.addEventListener('pagehide', savePosition);
});

/**
 * Delayed, non-blocking feedback for native document navigation.
 * Never cover a usable page while waiting for secondary resources.
 */
const pageLoader = (() => {
    const SHOW_DELAY = 200;
    let showTimer = null;
    let resetTimer = null;

    const overlay = document.createElement('div');
    overlay.id = 'global-page-loader';
    overlay.className = 'global-page-loader';
    overlay.setAttribute('aria-hidden', 'true');
    overlay.innerHTML = `
        <div class="global-page-loader__content" role="status" aria-live="polite">
            <span class="global-page-loader__sr-only">Loading page…</span>
            <aside class="global-page-loader__sidebar" aria-hidden="true">
                <div class="global-page-loader__sidebar-brand"></div>
                <div></div><div></div><div></div><div></div><div></div><div></div>
            </aside>
            <div class="global-page-loader__page">
            <header class="global-page-loader__header" aria-hidden="true"><div></div><div></div></header>
            <div class="global-page-loader__body" aria-hidden="true">
            <div class="global-page-loader__line global-page-loader__heading"></div>
            <div class="global-page-loader__line global-page-loader__subtitle"></div>
            <div class="global-page-loader__cards"><div></div><div></div><div></div></div>
            <div class="global-page-loader__panel"><div></div><div></div><div></div><div></div></div>
            </div></div>
        </div>
    `;
    document.body.append(overlay);

    const start = () => {
        window.clearTimeout(showTimer);
        overlay.classList.add('is-active');
        document.body.setAttribute('aria-busy', 'true');

        showTimer = window.setTimeout(() => {
            overlay.classList.add('is-visible');
            overlay.setAttribute('aria-hidden', 'false');
        }, SHOW_DELAY);
        window.clearTimeout(resetTimer);
        resetTimer = window.setTimeout(() => {
            stop();
            window.dispatchEvent(new Event('iqams:navigation-cancelled'));
        }, 60000);
    };

    const stop = () => {
        window.clearTimeout(resetTimer);
        window.clearTimeout(showTimer);
        overlay.classList.remove('is-visible', 'is-active');
        overlay.setAttribute('aria-hidden', 'true');
        document.body.removeAttribute('aria-busy');
    };

    return { start, stop };
})();

const requiresPasswordConfirmation = (form) => {
    if (form.hasAttribute('data-password-confirmation-required')) return true;

    const action = new URL(form.action, window.location.href).pathname.replace(/\/$/, '');
    const method = (form.querySelector('input[name="_method"]')?.value || form.method).toUpperCase();
    const resourceMutation = /^\/(departments|courses|instructors|non-teaching-staff|office-units|subjects|sections|students|schedules|attendance-logs|school-events)\/[^/]+$/.test(action)
        && ['PUT', 'PATCH', 'DELETE'].includes(method);

    return resourceMutation
        || /^\/admin\/leave-requests\/[^/]+$/.test(action)
        || /^\/roles\/users\/[^/]+$/.test(action)
        || /^\/users\/[^/]+\/(status|password\/reset)$/.test(action)
        || /^\/school-events\/[^/]+\/(publish|cancel)$/.test(action)
        || /^\/scanner-security\/(terminals|flags)\/[^/]+$/.test(action)
        || /^\/scanner-security\/users\/[^/]+\/qr\/regenerate$/.test(action);
};

const protectAutoSubmittedSensitiveForms = () => {
    document.querySelectorAll('form').forEach((form) => {
        if (!requiresPasswordConfirmation(form)) return;

        form.setAttribute('data-password-confirmation-required', '');

        // Scanner security's status select uses form.submit(), which bypasses
        // submit events. Route it through requestSubmit() so the modal opens.
        if (/^\/scanner-security\/flags\/[^/]+$/.test(new URL(form.action, window.location.href).pathname)) {
            form.submit = () => form.requestSubmit();
        }
    });
};

protectAutoSubmittedSensitiveForms();

document.addEventListener('submit', (event) => {
    const form = event.target;

    if (!(form instanceof HTMLFormElement) || form.hasAttribute('data-logout-confirmed')) {
        return;
    }

    if (requiresPasswordConfirmation(form)) {
        event.preventDefault();

        // Calling form.submit() after the password modal bypasses the browser's
        // submitter handling. Preserve the clicked button's name/value (such as
        // status=approved or status=rejected for leave requests) so the server
        // receives the intended action after confirmation.
        const submitter = event.submitter;
        let preservedSubmitter = form.querySelector('input[data-password-confirmation-submitter]');
        if (submitter?.name) {
            if (!preservedSubmitter) {
                preservedSubmitter = document.createElement('input');
                preservedSubmitter.type = 'hidden';
                preservedSubmitter.dataset.passwordConfirmationSubmitter = '';
                form.appendChild(preservedSubmitter);
            }
            preservedSubmitter.name = submitter.name;
            preservedSubmitter.value = submitter.value;
        } else {
            preservedSubmitter?.remove();
        }

        window.dispatchEvent(new CustomEvent('password-confirmation-required', { detail: { form } }));
        return;
    }

    const action = new URL(form.action, window.location.href);
    const isLogoutRequest = form.method.toLowerCase() === 'post' && /\/logout\/?$/.test(action.pathname);

    if (isLogoutRequest) {
        event.preventDefault();
        window.dispatchEvent(new CustomEvent('open-modal', { detail: 'confirm-logout' }));
    }
});

installNavigationFeedback(window, document, pageLoader);

// Shared lightweight feedback for login and admin CRUD submit actions.
const setFormSubmitLoading = (form) => {
    const button = form?.querySelector('button[type="submit"]:not([disabled])');
    if (!button || button.classList.contains('crud-submit-loading')) return;

    button.disabled = true;
    button.classList.add('crud-submit-loading');
    button.setAttribute('aria-busy', 'true');
};

window.setIqamsFormSubmitLoading = setFormSubmitLoading;

// Opt-in create forms that support consecutive data entry. The normal CRUD
// redirect remains the source of truth; this only prevents that redirect from
// replacing the open modal after a successful request.
const clearRepeatableFormErrors = (form) => {
    form.querySelectorAll('[data-repeatable-error]').forEach((element) => element.remove());
    form.querySelector('[data-repeatable-feedback]')?.remove();
};

const showRepeatableFormFeedback = (form, message, type = 'success') => {
    const feedback = document.createElement('p');
    feedback.dataset.repeatableFeedback = '';
    feedback.className = type === 'success'
        ? 'mb-4 rounded-md border border-green-200 bg-green-50 px-3 py-2 text-sm text-green-700'
        : 'mb-4 rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700';
    feedback.setAttribute('role', type === 'success' ? 'status' : 'alert');
    feedback.textContent = message;
    form.prepend(feedback);
};

const showRepeatableFormErrors = (form, errors = {}) => {
    const messages = Object.values(errors).flat().filter(Boolean);
    showRepeatableFormFeedback(form, messages[0] || 'Unable to save this record. Please review the form.', 'error');

    Object.entries(errors).forEach(([name, fieldMessages]) => {
        const field = form.querySelector(`[name="${CSS.escape(name)}"]`);
        if (!field || !fieldMessages?.[0]) return;
        const error = document.createElement('p');
        error.dataset.repeatableError = '';
        error.className = 'mt-1 text-sm text-red-600';
        error.textContent = fieldMessages[0];
        field.insertAdjacentElement('afterend', error);
    });
};

const refreshRepeatableList = (html) => {
    const currentList = document.querySelector('[data-repeatable-list]');
    if (!currentList || !html) return;

    const documentFragment = new DOMParser().parseFromString(html, 'text/html');
    const nextList = documentFragment.querySelector('[data-repeatable-list]');
    if (!nextList) return;

    Alpine.destroyTree(currentList);
    currentList.replaceWith(nextList);
    Alpine.initTree(nextList);
};

const showResponseToasts = (html) => {
    const toastSource = new DOMParser().parseFromString(html, 'text/html')
        .querySelector('[data-toast-notifications]');
    if (!toastSource) {
        window.dispatchEvent(new CustomEvent('toast', {
            detail: { type: 'success', title: 'Success', message: 'Saved successfully.' },
        }));
        return;
    }

    try {
        const notifications = JSON.parse(toastSource.dataset.toastNotifications || '[]');
        if (notifications.length === 0) {
            window.dispatchEvent(new CustomEvent('toast', {
                detail: { type: 'success', title: 'Success', message: 'Saved successfully.' },
            }));
            return;
        }

        notifications.forEach((notification) => window.dispatchEvent(new CustomEvent('toast', { detail: notification })));
    } catch {
        window.dispatchEvent(new CustomEvent('toast', {
            detail: { type: 'success', title: 'Success', message: 'Saved successfully.' },
        }));
    }
};

document.addEventListener('submit', async (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.matches('[data-repeatable-create]')) return;

    event.preventDefault();
    if (form.dataset.submitting === 'true') return;

    const button = event.submitter || form.querySelector('button[type="submit"]');
    form.dataset.submitting = 'true';
    clearRepeatableFormErrors(form);
    button && setFormSubmitLoading({ querySelector: () => button });

    try {
        const response = await fetch(form.action, {
            method: (form.method || 'POST').toUpperCase(),
            body: new FormData(form),
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        });

        if (response.status === 422) {
            showRepeatableFormErrors(form, (await response.json()).errors);
            return;
        }
        if (!response.ok) {
            let message = 'Unable to save this record. Please try again.';
            try { message = (await response.json()).message || message; } catch { /* HTML error response */ }
            showRepeatableFormFeedback(form, message, 'error');
            return;
        }

        const responseHtml = await response.text();
        form.reset();
        form.dispatchEvent(new CustomEvent('repeatable-form-reset', { bubbles: true }));
        clearRepeatableFormErrors(form);
        refreshRepeatableList(responseHtml);
        showResponseToasts(responseHtml);
    } catch {
        showRepeatableFormFeedback(form, 'Unable to save this record. Please check your connection and try again.', 'error');
    } finally {
        form.dataset.submitting = 'false';
        if (button) {
            button.disabled = false;
            button.classList.remove('crud-submit-loading');
            button.removeAttribute('aria-busy');
        }
    }
}, true);

document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || event.defaultPrevented) return;

    if (form.matches('[data-login-form]')) {
        const button = form.querySelector('[data-login-submit]');
        const label = form.querySelector('[data-login-label]');
        if (!button || button.disabled) return;
        button.disabled = true;
        button.classList.add('is-loading');
        button.setAttribute('aria-busy', 'true');
        if (label) label.textContent = 'Signing in…';
        return;
    }

    const button = event.submitter || form.querySelector('button:not([type]), button[type="submit"], input[type="submit"]');
    window.setTimeout(() => {
        if (!event.defaultPrevented && button && button.tagName === 'BUTTON') {
            setFormSubmitLoading({ querySelector: () => button });
        }
    }, 0);
});

window.addEventListener('pageshow', (event) => {
    if (!event.persisted) return;
    document.querySelectorAll('button.crud-submit-loading').forEach((button) => {
        button.disabled = false;
        button.classList.remove('crud-submit-loading');
        button.removeAttribute('aria-busy');
    });
});

