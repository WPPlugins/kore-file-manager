(() => {
    'use strict';

    const app = document.querySelector('#kore-fm');
    if (!app) return;

    const find = (selector) => app.querySelector(selector);
    const tree = find('.kore-fm-tree');
    const address = find('.kore-fm-address');
    const table = find('tbody');
    const search = find('input[type="search"]');
    const status = find('.kore-fm-status');
    const context = find('#kore-fm-context');
    const dialog = find('dialog');
    const previewText = find('pre');
    const previewStatus = find('.kore-fm-preview-status');
    const dates = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' });
    const number = new Intl.NumberFormat();
    const treeNodes = new Map();
    const history = [''];
    let historyIndex = 0;
    let path = '';
    let sort = 'name';
    let direction = 'asc';
    let page = 1;
    let pages = 1;
    let listRequest;
    let previewRequest;
    let searchTimer;
    let selectedControl;
    let contextTrigger;
    let deleting = false;
    const isPro = app.dataset.pro === 'true';
    const selectedFiles = new Map();
    const recursive = find('[data-tool="recursive"]');
    const details = find('.kore-fm-dialog-content');
    let reportRequest;
    function updateSelection() {
        find('.kore-fm-selection').textContent = selectedFiles.size ? selectedFiles.size + ' files selected' : 'Select files to bundle';
        const checks = [...app.querySelectorAll('.kore-fm-file-check')];
        const all = find('.kore-fm-select-all');
        all.checked = checks.length > 0 && checks.every(c => c.checked);
        all.indeterminate = checks.some(c => c.checked) && !all.checked;
        all.disabled = checks.length === 0;
    }
    function showInfo(title) {
        previewRequest?.abort(); reportRequest?.abort();
        find('#kore-fm-dialog-title').textContent = title;
        previewText.hidden = true; previewText.textContent = '';
        previewStatus.textContent = '';
        details.replaceChildren(); details.hidden = false;
        if (!dialog.open) dialog.showModal();
    }
    function upgrade() {
        showInfo('Meet Kore File Manager Pro');
        details.append(node('p', 'More clarity. Fewer repetitive tasks.', 'kore-fm-pro-tagline'));
        [['Search deeper', 'Find filenames across subfolders, with the same protected access rules.'], ['Bundle your files', 'Download up to 50 selected files in one ZIP archive.'], ['Understand your storage', 'See a breakdown of eligible file sizes by folder.']].forEach(([title, text]) => {
            const card = node('section', '', 'kore-fm-feature'); card.append(node('h3', title), node('p', text)); details.append(card);
        });
        details.append(node('p', 'Already have Pro? Install and activate the Kore File Manager Pro add-on from Plugins. It requires Kore File Manager 2.0 or newer.', 'kore-fm-upgrade-note'));
    }
    async function storageReport() {
        if (!isPro) { upgrade(); return; }
        showInfo('Storage report');
        const controller = new AbortController(); reportRequest = controller;
        previewStatus.textContent = 'Scanning ' + (path || 'WordPress root') + '\u2026';
        try {
            const result = await request('storage', path, {}, controller.signal);
            if (controller.signal.aborted) return;
            const scope = node('p', path || 'WordPress root', 'kore-fm-report-scope');
            const total = node('div', formatSize(result.bytes), 'kore-fm-report-total');
            details.append(scope, total, node('p', 'Eligible files \u00b7 ' + number.format(result.scanned) + ' items inspected'));
            Object.entries(result.groups).forEach(([name, bytes]) => {
                const row = node('div', '', 'kore-fm-report-row');
                const label = node('div'); label.append(node('span', name), node('strong', formatSize(bytes)));
                const track = node('div', '', 'kore-fm-meter'); const fill = node('span'); fill.style.width = (result.bytes ? bytes / result.bytes * 100 : 0) + '%'; track.append(fill); row.append(label, track); details.append(row);
            });
            if (!result.bytes) details.append(node('p', 'No eligible file sizes found in this scope.'));
            previewStatus.textContent = (result.partial ? 'Partial scan: reached the time, depth, or 5,000-item limit. Open a smaller folder for a more complete report. ' : 'Scan complete. ') + result.skipped + ' protected, unavailable, or unsupported items omitted. This is not total disk usage. Showing up to 20 largest groups.';
        } catch (error) { if (!controller.signal.aborted) previewStatus.textContent = error.message; }
    }
    async function downloadZip() {
        if (!isPro) { upgrade(); return; }
        if (app.dataset.zip !== 'true') { showInfo('ZIP extension required'); details.append(node('p', 'Ask your host to enable the PHP ZIP extension to use archive downloads.')); return; }
        if (!selectedFiles.size || selectedFiles.size > 50) { status.textContent = 'Select between 1 and 50 downloadable files using the checkboxes.'; return; }
        const paths = [...selectedFiles.keys()];
        const control = find('[data-tool="zip"]'); control.disabled = true;
        status.textContent = 'Preparing ZIP archive\u2026';
        try {
            const response = await fetch(app.dataset.endpoint, {method: 'POST', credentials: 'same-origin', body: new URLSearchParams(fields('zip', path, {paths: JSON.stringify(paths)}))});
            if (!response.ok || !(response.headers.get('Content-Type') || '').includes('application/zip')) {
                const error = await response.json().catch(() => null); throw new Error(error?.data?.message || 'The archive could not be downloaded.');
            }
            const blob = await response.blob(); const url = URL.createObjectURL(blob);
            const link = node('a'); link.href = url; link.download = 'kore-files.zip'; app.append(link); link.click(); link.remove(); setTimeout(() => URL.revokeObjectURL(url), 30000);
            status.textContent = 'ZIP downloaded with ' + paths.length + ' files.';
        } catch (error) { status.textContent = error.message; }
        finally { control.disabled = false; }
    }

    function node(tag, label, className) {
        const element = document.createElement(tag);
        if (label) element.textContent = label;
        if (className) element.className = className;
        return element;
    }

    function button(label, callback, className) {
        const element = node('button', label, className);
        element.type = 'button';
        element.addEventListener('click', callback);
        return element;
    }

    function select(control) {
        selectedControl?.setAttribute('aria-pressed', 'false');
        selectedControl?.closest('tr')?.classList.remove('kore-fm-selected');
        selectedControl = control;
        control?.setAttribute('aria-pressed', 'true');
        control?.closest('tr')?.classList.add('kore-fm-selected');
    }

    function selectionButton(label, open, className) {
        const control = button(label, () => select(control), className);
        control.setAttribute('aria-pressed', 'false');
        control.addEventListener('keydown', (event) => {
            if (event.key === 'Enter' && open) {
                event.preventDefault();
                if (!event.repeat) open();
            }
        });
        return control;
    }

    function closeContext(restoreFocus = false) {
        if (!contextTrigger) return;
        const trigger = contextTrigger;
        contextTrigger = null;
        trigger.setAttribute('aria-expanded', 'false');
        context.hidden = true;
        if (restoreFocus && trigger.isConnected) trigger.focus({ preventScroll: true });
    }

    function showContext(trigger, label, actions, x, y) {
        closeContext();
        select(label);
        contextTrigger = trigger;
        trigger.setAttribute('aria-expanded', 'true');
        context.replaceChildren(...actions.map(([name, run, className]) => button(name, () => {
            closeContext(true);
            run();
        }, className)));
        context.hidden = false;
        const bounds = context.getBoundingClientRect();
        context.style.left = Math.max(4, Math.min(x, document.documentElement.clientWidth - bounds.width - 4)) + 'px';
        context.style.top = Math.max(4, Math.min(y, document.documentElement.clientHeight - bounds.height - 4)) + 'px';
        context.firstElementChild.focus({ preventScroll: true });
    }

    function fields(operation, filePath, extra = {}) {
        return {
            action: app.dataset.action,
            nonce: app.dataset.nonce,
            operation,
            path: filePath,
            ...extra,
        };
    }

    async function request(operation, filePath, extra, signal) {
        const response = await fetch(app.dataset.endpoint, {
            method: 'POST',
            credentials: 'same-origin',
            body: new URLSearchParams(fields(operation, filePath, extra)),
            signal,
        });
        const payload = await response.json().catch(() => null);
        if (!response.ok || !payload?.success) {
            throw new Error(payload?.data?.message || 'The request failed. Refresh this page and try again.');
        }
        return payload.data;
    }

    function addFolder(container, name, folderPath) {
        const group = node('div', '', 'kore-fm-branch');
        const row = node('div', '', 'kore-fm-branch-row');
        const children = node('div', '', 'kore-fm-children');
        const open = () => navigate(folderPath);
        const label = selectionButton(name, open, 'kore-fm-folder-label');
        label.addEventListener('dblclick', open);
        const toggle = button('▸', () => setExpanded(branch, children.hidden), 'kore-fm-toggle');
        toggle.setAttribute('aria-label', 'Expand ' + name);
        toggle.setAttribute('aria-expanded', 'false');
        children.hidden = true;
        row.append(toggle, label);
        group.append(row, children);
        container.append(group);
        const branch = { folderPath, label, name, toggle, children, pending: null, next: 1 };
        treeNodes.set(folderPath, branch);
        return branch;
    }

    async function loadFolders(branch) {
        if (branch.pending) return branch.pending;
        branch.pending = (async () => {
            const notice = node('p', 'Loading folders…', 'kore-fm-tree-note');
            branch.children.append(notice);
            try {
                const result = await request('folders', branch.folderPath, { page: branch.next });
                result.entries.forEach((entry) => {
                    if (!treeNodes.has(entry.path)) addFolder(branch.children, entry.name, entry.path);
                });
                branch.next = result.page < result.pages ? result.page + 1 : 0;
                if (branch.next) {
                    const more = button('More folders', () => {
                        more.remove();
                        loadFolders(branch);
                    }, 'kore-fm-folder-label');
                    branch.children.append(more);
                }
            } catch (error) {
                const retry = button('Retry folders', () => {
                    retry.remove();
                    loadFolders(branch);
                }, 'kore-fm-folder-label');
                retry.title = error.message;
                branch.children.append(retry);
            } finally {
                notice.remove();
            }
        })();
        await branch.pending;
        branch.pending = null;
    }

    function setExpanded(branch, open) {
        branch.children.hidden = !open;
        branch.toggle.textContent = open ? '▾' : '▸';
        branch.toggle.setAttribute('aria-label', (open ? 'Collapse ' : 'Expand ') + branch.name);
        branch.toggle.setAttribute('aria-expanded', String(open));
        if (open && branch.next === 1 && !branch.children.childElementCount) {
            return loadFolders(branch);
        }
        return branch.pending;
    }

    const root = addFolder(tree, 'WordPress', '');

    async function showInTree(target) {
        let branch = root;
        for (const segment of target ? target.split('/') : []) {
            await setExpanded(branch, true);
            if (target !== path) return;
            const childPath = branch.folderPath ? branch.folderPath + '/' + segment : segment;
            let child = treeNodes.get(childPath);
            if (!child) {
                child = addFolder(branch.children, segment, childPath);
            }
            branch = child;
        }
        if (target !== path) return;
        tree.querySelector('[aria-current="location"]')?.removeAttribute('aria-current');
        branch.label.setAttribute('aria-current', 'location');
        setExpanded(branch, true);
    }

    function renderAddress() {
        address.replaceChildren();
        const parts = ['WordPress', ...(path ? path.split('/') : [])];
        parts.forEach((name, index) => {
            if (index) {
                const separator = node('span', '›');
                separator.setAttribute('aria-hidden', 'true');
                address.append(separator);
            }
            const destination = parts.slice(1, index + 1).join('/');
            if (index === parts.length - 1) {
                const current = node('span', name, 'kore-fm-current');
                current.setAttribute('aria-current', 'location');
                current.tabIndex = -1;
                address.append(current);
            } else {
                address.append(button(name, () => navigate(destination)));
            }
        });
        address.scrollLeft = address.scrollWidth;
    }

    function formatSize(bytes) {
        if (bytes === null) return '—';
        if (bytes < 1024) return number.format(bytes) + ' B';
        const units = ['KB', 'MB', 'GB', 'TB'];
        let unit = 0;
        let size = bytes / 1024;
        while (size >= 1024 && unit < units.length - 1) {
            size /= 1024;
            unit++;
        }
        return new Intl.NumberFormat(undefined, { maximumFractionDigits: 1 }).format(size) + ' ' + units[unit];
    }

    async function preview(entry) {
        previewRequest?.abort();
        const controller = new AbortController();
        previewRequest = controller;
        reportRequest?.abort(); details.hidden = true; details.replaceChildren();
        find('#kore-fm-dialog-title').textContent = entry.name;
        previewStatus.textContent = 'Loading preview…';
        previewText.hidden = true;
        previewText.textContent = '';
        if (!dialog.open) dialog.showModal();
        try {
            const result = await request('preview', entry.path, {}, controller.signal);
            if (controller.signal.aborted) return;
            previewText.textContent = result.content;
            previewText.hidden = result.content === '';
            previewStatus.textContent = result.truncated ? 'Showing the first 256 KB.' : (result.content ? '' : 'This file is empty.');
        } catch (error) {
            if (!controller.signal.aborted) previewStatus.textContent = error.message;
        }
    }

    function download(entry) {
        const form = node('form');
        form.method = 'post';
        form.action = app.dataset.endpoint;
        form.target = '_blank';
        form.rel = 'noopener';
        form.hidden = true;
        Object.entries(fields('download', entry.path)).forEach(([name, value]) => {
            const input = node('input');
            input.type = 'hidden';
            input.name = name;
            input.value = value;
            form.append(input);
        });
        app.append(form);
        form.submit();
        form.remove();
    }

    async function copyPath(entry) {
        try {
            await navigator.clipboard.writeText(entry.path);
            status.textContent = 'Copied ' + entry.path;
        } catch {
            window.prompt('Copy this WordPress-relative path.', entry.path);
        }
    }

    async function deleteEntry(entry) {
        if (deleting) return;
        deleting = true;
        const currentFolder = path;
        try {
            status.textContent = 'Inspecting deletion…';
            const plan = await request('delete_preview', entry.path, {nonce: app.dataset.deleteNonce, revision: entry.delete_revision});
            const confirmation = window.prompt('Permanently delete ' + plan.count + ' item(s), ' + formatSize(plan.bytes) + ', from ' + entry.path + '?\n\nThis cannot be undone. Type the exact name to confirm: ' + entry.name);
            if (confirmation === null) { status.textContent = 'Deletion canceled.'; return; }
            if (confirmation !== entry.name) { status.textContent = 'Name did not match. Nothing was deleted.'; return; }
            status.textContent = 'Deleting…';
            const result = await request('delete', entry.path, {
                nonce: app.dataset.deleteNonce,
                revision: entry.delete_revision,
                token: plan.token,
                confirmation,
            });
            if (entry.folder) {
                const branch = treeNodes.get(entry.path);
                branch?.label.closest('.kore-fm-branch').remove();
                treeNodes.delete(entry.path);
            }
            if (path === currentFolder) await load();
            status.textContent = 'Deleted ' + result.deleted + ' item(s).';
        } catch (error) {
            status.textContent = error.message;
        } finally {
            deleting = false;
        }
    }

    function renderRows(entries) {
        closeContext();
        if (table.contains(selectedControl)) select();
        selectedFiles.clear();
        const rows = document.createDocumentFragment();
        for (const entry of entries) {
            const row = node('tr');
            const checkCell = node('td', '', 'kore-fm-check');
            if (entry.download) {
                const check = node('input', '', 'kore-fm-file-check'); check.type = 'checkbox'; check.setAttribute('aria-label', 'Select ' + entry.name);
                check.addEventListener('change', () => { if (check.checked) selectedFiles.set(entry.path, entry); else selectedFiles.delete(entry.path); updateSelection(); });
                checkCell.append(check);
            }
            const name = node('td', '', 'kore-fm-name');
            const icon = node('span', '', 'dashicons dashicons-' + (entry.folder ? 'category' : 'media-default'));
            icon.setAttribute('aria-hidden', 'true');
            const openFolder = entry.open ? () => {
                navigate(entry.path);
                find('.kore-fm-current').focus({ preventScroll: true });
            } : null;
            const open = openFolder || (entry.download ? () => download(entry) : null);
            const label = selectionButton(entry.name, open, 'kore-fm-file-label');
            const nameWrap = node('span', '', 'kore-fm-name-wrap'); nameWrap.append(label);
            if (recursive.checked && search.value.trim()) nameWrap.append(node('small', entry.path, 'kore-fm-result-path'));
            name.append(icon, nameWrap);
            const size = node('td', formatSize(entry.size));
            if (entry.size !== null) size.title = number.format(entry.size) + ' bytes';
            const actionCell = node('td', '', 'kore-fm-actions');
            const actions = [];
            if (openFolder) actions.push(['Open folder', openFolder]);
            if (entry.preview) actions.push(['Preview', () => preview(entry)]);
            if (entry.download) actions.push(['Download', () => download(entry)]);
            if (entry.path) actions.push(['Copy path', () => copyPath(entry)]);
            if (entry.delete_revision) actions.push(['Delete', () => deleteEntry(entry), 'kore-fm-delete']);
            if (actions.length) {
                const showAtButton = () => {
                    const bounds = trigger.getBoundingClientRect();
                    showContext(trigger, label, actions, bounds.left, bounds.bottom + 2);
                };
                const trigger = button('Actions', () => {
                    if (contextTrigger === trigger) closeContext(true);
                    else showAtButton();
                });
                trigger.title = 'Actions for ' + entry.name;
                trigger.setAttribute('aria-controls', context.id);
                trigger.setAttribute('aria-expanded', 'false');
                actionCell.append(trigger);
                row.addEventListener('contextmenu', (event) => {
                    event.preventDefault();
                    if (event.clientX || event.clientY) {
                        showContext(trigger, label, actions, event.clientX, event.clientY);
                    } else {
                        showAtButton();
                    }
                });
            }
            row.addEventListener('click', (event) => {
                if (actionCell.contains(event.target) || checkCell.contains(event.target)) return;
                select(label);
                label.focus({ preventScroll: true });
            });
            row.addEventListener('dblclick', (event) => {
                if (!actionCell.contains(event.target) && !checkCell.contains(event.target)) open?.();
            });
            row.append(
                checkCell, name,
                node('td', entry.type),
                node('td', entry.modified === null ? '—' : dates.format(new Date(entry.modified * 1000))),
                size,
                node('td', entry.access, 'kore-fm-access'),
                actionCell,
            );
            rows.append(row);
        }
        if (!entries.length) {
            const row = node('tr'); const cell = node('td', 'No files to display. Try another folder or search.', 'kore-fm-empty'); cell.colSpan = 7; row.append(cell); rows.append(row);
        }
        table.replaceChildren(rows); updateSelection();
    }

    function updateControls() {
        find('[data-nav="back"]').disabled = historyIndex === 0;
        find('[data-nav="forward"]').disabled = historyIndex === history.length - 1;
        find('[data-nav="up"]').disabled = !path;
        find('[data-page="prev"]').disabled = page <= 1;
        find('[data-page="next"]').disabled = page >= pages;
        app.querySelectorAll('[data-sort]').forEach(control => { control.disabled = isPro && recursive.checked && !!search.value.trim(); });
        app.querySelectorAll('[data-column]').forEach((header) => {
            if (header.dataset.column === sort) {
                header.setAttribute('aria-sort', direction === 'asc' ? 'ascending' : 'descending');
            } else {
                header.removeAttribute('aria-sort');
            }
        });
    }

    async function load() {
        clearTimeout(searchTimer);
        listRequest?.abort();
        const controller = new AbortController();
        listRequest = controller;
        const query = search.value.trim();
        status.textContent = 'Loading files…';
        updateControls();
        try {
            const result = await request(isPro && recursive.checked && query ? 'recursive' : 'list', path, { query, sort, direction, page }, controller.signal);
            if (controller.signal.aborted) return;
            renderRows(result.entries);
            page = result.page;
            pages = result.pages;
            const total = number.format(result.count);
            status.textContent = result.count
                ? total + (result.count === 1 ? ' item' : ' items') + (pages > 1 ? ' · Page ' + page + ' of ' + pages : '')
                : (query ? 'No matching files or folders.' : 'This folder is empty.');
            if (result.partial) status.textContent += ' \u00b7 Partial scan: open a smaller folder to search further.';
            if (result.skipped) status.textContent += ' \u00b7 ' + result.skipped + ' items omitted.';
        } catch (error) {
            if (controller.signal.aborted) return;
            renderRows([]);
            page = pages = 1;
            status.textContent = error.message;
        }
        find('.kore-fm-table-wrap').setAttribute('aria-busy', 'false');
        updateControls();
    }

    function navigate(target, remember = true) {
        if (remember && target !== path) {
            history.splice(historyIndex + 1, history.length, target);
            historyIndex++;
        }
        path = target;
        page = pages = 1;
        search.value = '';
        select();
        renderRows([]);
        renderAddress();
        showInTree(target);
        load();
    }

    find('[data-nav="back"]').addEventListener('click', () => navigate(history[--historyIndex], false));
    find('[data-nav="forward"]').addEventListener('click', () => navigate(history[++historyIndex], false));
    find('[data-nav="up"]').addEventListener('click', () => navigate(path.split('/').slice(0, -1).join('/')));
    find('[data-nav="refresh"]').addEventListener('click', load);
    find('[data-page="prev"]').addEventListener('click', () => { page--; load(); });
    find('[data-page="next"]').addEventListener('click', () => { page++; load(); });
    app.querySelectorAll('[data-sort]').forEach((control) => control.addEventListener('click', () => {
        const field = control.dataset.sort;
        direction = field === sort && direction === 'asc' ? 'desc' : 'asc';
        sort = field;
        page = 1;
        load();
    }));
    search.addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => { page = 1; load(); }, 250);
    });
    find('.kore-fm-search').addEventListener('submit', (event) => {
        event.preventDefault();
        page = 1;
        load();
    });
    dialog.addEventListener('close', () => {
        previewRequest?.abort(); reportRequest?.abort();
        previewText.textContent = ''; details.replaceChildren();
    });
    context.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            event.preventDefault();
            closeContext(true);
        }
    });
    context.addEventListener('focusout', (event) => {
        if (!context.contains(event.relatedTarget) && event.relatedTarget !== contextTrigger) closeContext();
    });
    document.addEventListener('pointerdown', (event) => {
        if (contextTrigger && !context.contains(event.target) && !contextTrigger.contains(event.target)) closeContext();
    });
    window.addEventListener('resize', () => closeContext(true));
    window.addEventListener('scroll', (event) => {
        if (event.target !== context) closeContext(true);
    }, true);

    app.querySelectorAll('[data-location]').forEach(control => control.addEventListener('click', () => navigate(control.dataset.location)));
    find('[data-tool="storage"]').addEventListener('click', storageReport);
    find('[data-tool="zip"]').addEventListener('click', downloadZip);
    recursive.addEventListener('change', () => { if (!isPro) { recursive.checked = false; upgrade(); return; } page = 1; load(); });
    find('.kore-fm-select-all').addEventListener('change', event => {
        const checked = event.target.checked;
        app.querySelectorAll('.kore-fm-file-check').forEach(check => { check.checked = checked; check.dispatchEvent(new Event('change')); }); updateSelection();
    });
    navigate('');
})();
