/*
 * asset/frontend-blocks-cart.js - Versione 2.8.2
 * Author: Gianfranco Greco con Codice Sorgente
 * Copyright (c) 2025 Gianfranco Greco
 * Licensed under the GNU GPL v2 or later: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * Carrello a blocchi (WooCommerce Cart block): il carrello classico usa i filtri PHP
 * woocommerce_cart_item_name / woocommerce_cart_item_class, che il blocco ignora.
 * Qui gli stessi dati arrivano dalla Store API (extensions['stakko-bundle']):
 * - classi sulle righe (cornice del bundle) con il filtro cartItemClass;
 * - una riga di intestazione sopra il bundle con "Bundle: ...", "Modifica Bundle" ed "Elimina bundle";
 * - il cestino delle singole righe del bundle è nascosto (CSS): si elimina il bundle intero;
 * - bundle a riga unica (riga di tipo stakko_bundle): "Modifica Bundle" sotto il nome, con la chiave della riga.
*/
(function () {
    'use strict';

    var __ = wp.i18n.__;
    var sprintf = wp.i18n.sprintf;
    var NS = 'stakko-bundle';
    var bundles = {}; // bundle_id -> { name, edit_url, color, keys: [cart item key] }

    function bundleData(extensions) {
        var d = extensions && extensions[NS];
        return d && d.bundle_id ? d : null;
    }

    function rowClasses(d) {
        return ['stakko-cart-item-child', 'stakko-group-' + d.position, 'stakko-bundle-color-' + (d.color === 2 ? 2 : 1), 'stakko-bid-' + d.bundle_id];
    }

    function rememberBundle(d, key) {
        var b = bundles[d.bundle_id] || (bundles[d.bundle_id] = { keys: [] });
        b.name = d.bundle_name;
        b.edit_url = d.edit_url;
        b.color = d.color === 2 ? 2 : 1;
        if (key && b.keys.indexOf(key) === -1) b.keys.push(key);
    }

    // 1. Classi delle righe con il filtro del blocco
    function registerFilters() {
        var api = window.wc && window.wc.blocksCheckout;
        if (!api || typeof api.registerCheckoutFilters !== 'function') return;
        api.registerCheckoutFilters(NS, {
            cartItemClass: function (value, extensions, args) {
                var d = bundleData(extensions);
                // Solo nel carrello: il riepilogo del checkout resta com'è (come nel classico)
                if (!d || (args && args.context && args.context !== 'cart')) return value;
                rememberBundle(d, args && args.cartItem ? args.cartItem.key : null);
                return (value ? value + ' ' : '') + rowClasses(d).join(' ');
            }
        });
    }

    function getStore() {
        var data = window.wp && window.wp.data;
        if (!data || !data.select) return null;
        var store = data.select('wc/store/cart');
        return store && typeof store.getCartData === 'function' ? store : null;
    }

    // Rete di sicurezza: se il filtro è stato registrato dopo il primo disegno del carrello,
    // le classi si ricavano dai dati del carrello (stesso ordine delle righe)
    var GROUP_CLASS_RE = /^stakko-(cart-item-child|group-(start|middle|end|single)|bundle-color-\d|bid-.+)$/;
    function syncRowsFromStore() {
        var store = getStore();
        if (!store) return;
        var items = (store.getCartData() || {}).items || [];
        Object.keys(bundles).forEach(function (id) { bundles[id].keys = []; });
        items.forEach(function (item) {
            var d = bundleData(item.extensions);
            if (d) rememberBundle(d, item.key);
        });
        var rows = document.querySelectorAll('.wc-block-cart .wc-block-cart-items tbody tr.wc-block-cart-items__row');
        if (!items.length || rows.length !== items.length) return;
        Array.prototype.forEach.call(rows, function (row, idx) {
            syncSingleLineEditLink(row, items[idx]);
            var d = bundleData(items[idx].extensions);
            var wanted = d ? rowClasses(d) : [];
            var current = Array.prototype.filter.call(row.classList, function (c) { return GROUP_CLASS_RE.test(c); });
            // Tocca il DOM solo se serve: ogni modifica riattiva l'observer
            if (current.slice().sort().join(' ') === wanted.slice().sort().join(' ')) return;
            current.forEach(function (c) { row.classList.remove(c); });
            wanted.forEach(function (c) { row.classList.add(c); });
        });
    }

    // Bundle a riga unica (la riga è il prodotto bundle): "Modifica bundle" sotto il nome, come nel carrello classico.
    // L'ID per la modifica è la chiave della riga.
    function syncSingleLineEditLink(row, item) {
        var existing = row.querySelector('.stakko-single-line-actions');
        if (!item || item.type !== 'stakko_bundle' || !item.permalink) {
            if (existing) existing.remove();
            return;
        }
        var url = item.permalink + (item.permalink.indexOf('?') === -1 ? '?' : '&') + 'stakko_edit=' + encodeURIComponent(item.key);
        if (existing) {
            var current = existing.querySelector('a');
            if (current && current.getAttribute('href') !== url) current.setAttribute('href', url);
            return;
        }
        var target = row.querySelector('.wc-block-cart-item__product');
        if (!target) return;
        var box = document.createElement('div');
        box.className = 'stakko-cart-bundle-info stakko-single-line-actions';
        var actions = document.createElement('span');
        actions.className = 'stakko-bundle-actions';
        var edit = document.createElement('a');
        edit.className = 'stakko-edit-bundle-link';
        edit.href = url;
        edit.textContent = __('Edit bundle', 'stakko-bundle');
        actions.appendChild(edit);
        box.appendChild(actions);
        target.appendChild(box);
    }

    function bundleIdFromRow(row) {
        var match = (' ' + row.className + ' ').match(/ stakko-bid-([A-Za-z0-9_-]+) /);
        return match ? match[1] : null;
    }

    // 2. Intestazione del bundle: una riga in più subito prima della prima riga del bundle
    function buildHeader(id, data, colspan) {
        var tr = document.createElement('tr');
        tr.className = 'stakko-bundle-header stakko-cart-item-child stakko-bundle-color-' + data.color;
        tr.setAttribute('data-stakko-bundle-id', id);
        var td = document.createElement('td');
        td.colSpan = colspan;
        var box = document.createElement('div');
        box.className = 'stakko-cart-bundle-info stakko-bundle-header-inner';
        box.setAttribute('data-stakko-bundle-id', id);

        var label = document.createElement('span');
        label.className = 'stakko-bundle-label';
        label.textContent = sprintf(
            /* translators: %s: bundle product name. */
            __('Bundle: %s', 'stakko-bundle'),
            data.name || ''
        );
        box.appendChild(label);

        var actions = document.createElement('span');
        actions.className = 'stakko-bundle-actions';
        if (data.edit_url) {
            var edit = document.createElement('a');
            edit.className = 'stakko-edit-bundle-link';
            edit.href = data.edit_url;
            edit.textContent = __('Edit bundle', 'stakko-bundle');
            actions.appendChild(edit);
        }
        var remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'stakko-remove-bundle-link';
        remove.setAttribute('data-stakko-bundle-id', id);
        remove.textContent = __('Remove bundle', 'stakko-bundle');
        actions.appendChild(remove);
        box.appendChild(actions);

        td.appendChild(box);
        tr.appendChild(td);
        return tr;
    }

    function syncHeaders() {
        var cart = document.querySelector('.wc-block-cart');
        if (!cart) return;
        var firstRows = {};
        Array.prototype.forEach.call(cart.querySelectorAll('tr.wc-block-cart-items__row.stakko-cart-item-child'), function (row) {
            var id = bundleIdFromRow(row);
            if (id && !firstRows[id]) firstRows[id] = row;
        });
        // Intestazioni di bundle non più nel carrello
        Array.prototype.forEach.call(cart.querySelectorAll('tr.stakko-bundle-header'), function (h) {
            if (!firstRows[h.getAttribute('data-stakko-bundle-id')]) h.remove();
        });
        Object.keys(firstRows).forEach(function (id) {
            var row = firstRows[id];
            var data = bundles[id];
            if (!data) return;
            var header = cart.querySelector('tr.stakko-bundle-header[data-stakko-bundle-id="' + id + '"]');
            if (!header) header = buildHeader(id, data, row.children.length || 1);
            // Il colore alternato cambia se cambia l'ordine dei bundle nel carrello
            var colorClass = 'stakko-bundle-color-' + data.color;
            if (!header.classList.contains(colorClass)) {
                header.classList.remove('stakko-bundle-color-1', 'stakko-bundle-color-2');
                header.classList.add(colorClass);
            }
            if (row.previousElementSibling !== header) row.parentNode.insertBefore(header, row);
        });
    }

    var scheduled = false;
    function scheduleSync() {
        if (scheduled) return;
        scheduled = true;
        window.requestAnimationFrame(function () {
            scheduled = false;
            syncRowsFromStore();
            syncHeaders();
        });
    }

    function observe() {
        // Il blocco ridisegna le righe a ogni aggiornamento del carrello: ripassiamo dopo ogni modifica
        var observer = new MutationObserver(function (mutations) {
            for (var i = 0; i < mutations.length; i++) {
                var t = mutations[i].target;
                // Ignora le modifiche dentro le nostre intestazioni
                if (t && t.closest && t.closest('.stakko-bundle-header')) continue;
                scheduleSync();
                return;
            }
        });
        observer.observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['class'] });
        scheduleSync();
    }

    // 3. "Elimina bundle": basta togliere una riga, il server toglie tutte le altre del bundle
    function removeBundle(id, button) {
        var data = bundles[id];
        var key = data && data.keys.length ? data.keys[0] : null;
        if (!key) return;
        if (!window.confirm(__('Remove the whole bundle from the cart?', 'stakko-bundle'))) return;
        var dispatch = window.wp && window.wp.data && window.wp.data.dispatch ? window.wp.data.dispatch('wc/store/cart') : null;
        if (dispatch && typeof dispatch.removeItemFromCart === 'function') {
            button.disabled = true;
            button.classList.add('is-loading');
            Promise.resolve(dispatch.removeItemFromCart(key)).catch(function () {
                button.disabled = false;
                button.classList.remove('is-loading');
            });
            return;
        }
        // Senza lo store: clic sul cestino (nascosto) della prima riga, saltando la conferma qui sotto
        var row = document.querySelector('.wc-block-cart tr.wc-block-cart-items__row.stakko-bid-' + id);
        var link = row ? row.querySelector('.wc-block-cart-item__remove-link') : null;
        if (link) {
            skipConfirm = true;
            link.click();
            skipConfirm = false;
        }
    }

    var skipConfirm = false;
    document.addEventListener('click', function (e) {
        var target = e.target && e.target.closest ? e.target : null;
        if (!target) return;
        var removeBtn = target.closest('.stakko-remove-bundle-link');
        if (removeBtn && removeBtn.closest('.wc-block-cart')) {
            e.preventDefault();
            removeBundle(removeBtn.getAttribute('data-stakko-bundle-id'), removeBtn);
            return;
        }
        // Cestino di una riga del bundle (nascosto via CSS, ma un tema può mostrarlo):
        // conferma in fase di cattura, prima del gestore di React
        var link = target.closest('.wc-block-cart-item__remove-link');
        if (!link || skipConfirm || !link.closest('tr.stakko-cart-item-child')) return;
        if (!window.confirm(__('Removing this item will remove the whole bundle from the cart. Do you want to continue?', 'stakko-bundle'))) {
            e.preventDefault();
            e.stopPropagation();
            e.stopImmediatePropagation();
        }
    }, true);

    registerFilters();
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', observe);
    } else {
        observe();
    }
})();
