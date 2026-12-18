/* global aureliaCompare, jQuery */
(() => {
    'use strict';
    const config = window.aureliaCompare;
    if (!config) return;
    let nonce = '';
    let busy = false;
    let refreshPending = false;
    let lastRefresh = 0;
    let dialog;
    let trigger;
    let replaceId = null;
    let searchVersion = 0;
    const roots = () => [...document.querySelectorAll('[data-aurelia-compare]')];
    const element = (tag, text, attributes = {}) => {
        const node = document.createElement(tag);
        if (text !== null) node.textContent = text;
        Object.entries(attributes).forEach(([key, value]) => node.setAttribute(key, value));
        return node;
    };
    function showError(message) {
        roots().forEach(root => {
            const error = root.querySelector('.ac-error');
            error.textContent = message;
            error.hidden = false;
            root.querySelector('[data-ac-retry]').hidden = false;
        });
        if (dialog?.open) dialog.querySelector('.ac-picker-status').textContent = message;
    }
    async function request(action, values = {}) {
        const controller = new AbortController();
        const timer = setTimeout(() => controller.abort(), 15000);
        try {
            const response = await fetch(config.endpoint, {
                method: 'POST', credentials: 'same-origin', cache: 'no-store',
                headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'},
                body: new URLSearchParams({action, ...values}).toString(), signal: controller.signal
            });
            let result;
            try { result = await response.json(); }
            catch { throw new Error(config.error); }
            if (!response.ok || !result.success) throw new Error(result.data?.message || config.error);
            return result.data;
        } catch (error) {
            if (error.name === 'AbortError') throw new Error('Kết nối quá lâu. Hãy tải lại danh sách để kiểm tra kết quả.');
            if (error instanceof TypeError) throw new Error(config.error);
            throw error;
        } finally { clearTimeout(timer); }
    }
    function replaceRoots(html, focus) {
        const template = document.createElement('template');
        template.innerHTML = html.trim();
        const next = template.content.firstElementChild;
        if (!next?.matches('[data-aurelia-compare]')) throw new Error(config.error);
        roots().forEach(root => {
            const copy = next.cloneNode(true);
            root.replaceWith(copy);
            if (focus) {
                const status = copy.querySelector('[role="status"], [role="alert"]');
                status?.setAttribute('tabindex', '-1');
                status?.focus();
            }
        });
    }
    function setBusy(value) {
        roots().forEach(root => {
            if (value) root.setAttribute('aria-busy', 'true');
            else root.removeAttribute('aria-busy');
            root.querySelectorAll('button').forEach(button => { button.disabled = value; });
        });
        dialog?.querySelectorAll('button:not([data-ac-close])').forEach(button => { button.disabled = value; });
    }
    async function update(change) {
        if (!roots().length) return;
        if (busy) { if (!change) refreshPending = true; return; }
        if (!change && Date.now() - lastRefresh < 250) return;
        busy = true;
        setBusy(true);
        try {
            if (change && !nonce) nonce = (await request('aurelia_compare_state')).nonce;
            const data = await request(change ? 'aurelia_compare_change' : 'aurelia_compare_state', change ? {...change, nonce} : {});
            if (typeof data.html !== 'string' || typeof data.nonce !== 'string') throw new Error(config.error);
            nonce = data.nonce;
            if (change && dialog?.open) dialog.close();
            replaceRoots(data.html, Boolean(change));
            lastRefresh = Date.now();
            if (change && window.jQuery) {
                if (change.operation !== 'add') {
                    jQuery(`a.compare[data-product_id="${Number(change.product_id)}"]`).removeClass('added')
                        .find('input[type="checkbox"]').prop('checked', false);
                }
                window.yithCompare?.refreshFragments?.();
                window.yithCompare?.refreshCounter?.();
            }
        } catch (error) {
            nonce = '';
            showError(error.message || config.error);
        } finally {
            busy = false;
            setBusy(false);
            if (refreshPending) { refreshPending = false; lastRefresh = 0; update(); }
        }
    }
    function buildDialog() {
        dialog = element('dialog', null, {class: 'ac-picker', 'aria-labelledby': 'ac-picker-title'});
        const header = element('div', null, {class: 'ac-picker-heading'});
        header.append(element('h2', 'Chọn sản phẩm', {id: 'ac-picker-title'}));
        const close = element('button', 'Đóng', {type: 'button', 'data-ac-close': ''});
        close.addEventListener('click', () => dialog.close());
        header.append(close);
        const form = element('form', null, {class: 'ac-picker-form'});
        const input = element('input', null, {id: 'ac-product-query', type: 'search', maxlength: '80', autocomplete: 'off'});
        form.append(element('label', 'Tên hoặc từ khóa sản phẩm', {for: 'ac-product-query'}), input, element('button', 'Tìm sản phẩm', {type: 'submit'}));
        form.addEventListener('submit', event => { event.preventDefault(); search(input.value); });
        dialog.append(header, form, element('p', '', {class: 'ac-picker-status', role: 'status'}), element('ul', null, {class: 'ac-picker-results'}));
        dialog.addEventListener('close', () => { searchVersion++; if (trigger?.isConnected) trigger.focus(); });
        document.body.append(dialog);
    }
    async function search(query) {
        const version = ++searchVersion;
        const status = dialog.querySelector('.ac-picker-status');
        const list = dialog.querySelector('.ac-picker-results');
        status.textContent = 'Đang tìm sản phẩm…';
        list.replaceChildren();
        try {
            const data = await request('aurelia_compare_search', {query});
            if (version !== searchVersion || !dialog.open) return;
            status.textContent = data.items.length ? 'Chọn một sản phẩm bên dưới. Sản phẩm đã chọn hoặc không khả dụng được loại khỏi kết quả.' : 'Không có sản phẩm phù hợp. Hãy thử tên khác.';
            data.items.forEach(item => {
                const li = element('li');
                const summary = element('div');
                summary.append(element('strong', item.name), element('p', item.price || 'Chưa có giá'));
                const choose = element('button', replaceId ? 'Thay bằng sản phẩm này' : 'Thêm vào so sánh', {type: 'button', 'data-ac-choice': item.id});
                choose.addEventListener('click', () => update({operation: replaceId ? 'replace' : 'add', product_id: replaceId || '', target_id: item.id}));
                li.append(summary, choose);
                list.append(li);
            });
        } catch (error) { if (version === searchVersion) status.textContent = error.message || config.error; }
    }
    function openPicker(source, id = null) {
        if (busy) return;
        trigger = source;
        replaceId = id;
        if (!dialog) buildDialog();
        dialog.querySelector('#ac-picker-title').textContent = id ? 'Thay thế sản phẩm so sánh' : 'Thêm sản phẩm so sánh';
        dialog.querySelector('input').value = '';
        dialog.showModal();
        dialog.querySelector('input').focus();
        search('');
    }
    document.addEventListener('click', event => {
        if (!(event.target instanceof Element)) return;
        const remove = event.target.closest('[data-ac-remove]');
        if (remove) { event.preventDefault(); update({operation: 'remove', product_id: remove.dataset.acRemove}); return; }
        const replace = event.target.closest('[data-ac-replace]');
        if (replace) { event.preventDefault(); openPicker(replace, replace.dataset.acReplace); return; }
        const add = event.target.closest('[data-ac-add]');
        if (add) { event.preventDefault(); openPicker(add); return; }
        if (event.target.closest('[data-ac-retry]')) { event.preventDefault(); lastRefresh = 0; update(); return; }
        if (event.target.closest('a.compare.added, .yith-woocompare-open a, a.yith-woocompare-open')) {
            if (event.target.matches('input[type="checkbox"]')) return;
            event.preventDefault(); event.stopImmediatePropagation(); window.location.assign(config.pageUrl);
        }
    }, true);
    // Initial DOM setup already fetches once; pageshow is needed only for bfcache restoration.
    window.addEventListener('pageshow', event => { if (event.persisted) { lastRefresh = 0; update(); } });
    window.addEventListener('focus', () => update());
    if (window.jQuery) jQuery(document).on('yith_woocompare_product_added yith_woocompare_product_removed', () => { lastRefresh = 0; update(); });
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => update());
    else update();
})();
