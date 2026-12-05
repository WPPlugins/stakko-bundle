/*
 * asset/admin.js - Versione 2.6.2
 * Author: Gianfranco Greco con Codice Sorgente
 * Copyright (c) 2025 Gianfranco Greco
 * Licensed under the GNU GPL v2 or later: https://www.gnu.org/licenses/gpl-2.0.html
*/

jQuery(document).ready(function ($) {
    const { __ } = wp.i18n;
    const $groupsContainer = $('#bundle_groups_container');

    // --- UTILS ---
    // Escape per testo e attributi nei template HTML. La & non viene toccata: i nomi prodotto
    // arrivano già con entità (es. &#8211;) e un'entità non può chiudere un attributo né aprire un tag.
    function escHtml(value) {
        return String(value ?? '').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }
    function formatProduct(product) {
        if (product.loading) return product.text;
        var imageHtml = product.image_url ? `<div class="select2-result-product__image"><img src="${escHtml(product.image_url)}" /></div>` : '';
        return $(`<div class="select2-result-product clearfix">${imageHtml}<div class="select2-result-product__meta"><div class="select2-result-product__title">${escHtml(product.text)}</div></div></div>`);
    }
    function formatProductSelection(product) { return product.text || product.id; }

    // Funzioni comuni a disposizione degli script che si agganciano (es. Pro).
    window.stakkoEditor = Object.assign(window.stakkoEditor || {}, { escHtml });

    // --- PUNTI DI AGGANCIO (wp.hooks) ---
    // Modalità di selezione del gruppo: elenco di { value, label } (label non ancora escapata).
    // La Pro aggiunge le sue modalità con il filtro 'stakko.editor.selectionModes'.
    function getSelectionModes(groupIndex, data) {
        return wp.hooks.applyFilters('stakko.editor.selectionModes', [
            { value: 'single', label: __('Single', 'stakko-bundle') },
            { value: 'multiple', label: __('Multiple', 'stakko-bundle') }
        ], groupIndex, data);
    }

    // Modalità che usano i campi Q.tà min/max del gruppo (.rule-multiple).
    // Filtro 'stakko.editor.multipleRuleModes': la Pro aggiunge le sue modalità.
    function getMultipleRuleModes() {
        return wp.hooks.applyFilters('stakko.editor.multipleRuleModes', ['multiple']);
    }

    // --- LOGICA VISIBILITÀ SETTINGS (FIX UI ROBUSTO) ---
    // Azione 'stakko.editor.productRowsVisibility' ($group, mode): mostra/nasconde i campi
    // delle righe prodotto in base alla modalità (la Pro gestisce Min/Step).
    function toggleProductSettingsVisibility($group) {
        const mode = $group.find('select.selection-mode-select').val();
        wp.hooks.doAction('stakko.editor.productRowsVisibility', $group, mode);
    }

    // Azione 'stakko.editor.groupFieldsVisibility' ($group, mode): mostra/nasconde i campi
    // del gruppo in base alla modalità (la Pro gestisce prezzo del gruppo e visualizzazione prezzi).
    function togglePriceOverrideVisibility($group) {
        const mode = $group.find('select.selection-mode-select').val();
        wp.hooks.doAction('stakko.editor.groupFieldsVisibility', $group, mode);
    }

    // Azione 'stakko.editor.init' ($groupsContainer): gli script agganciati registrano qui
    // i loro listener (delegati sul contenitore dei gruppi).
    wp.hooks.doAction('stakko.editor.init', $groupsContainer);

    $('.bundle-group').each(function () {
        const $group = $(this);
        toggleProductSettingsVisibility($group);
        togglePriceOverrideVisibility($group);
    });

    // Listener su cambio modalità
    $groupsContainer.on('change', '.selection-mode-select', function () {
        const $group = $(this).closest('.bundle-group');
        const mode = $(this).val();

        $group.find('.rule-field').hide();
        $group.find('.rule-multiple').toggle(getMultipleRuleModes().includes(mode));
        // Azione 'stakko.editor.modeChanged' ($group, mode): campi regola delle altre modalità (es. il totale esatto della Pro).
        wp.hooks.doAction('stakko.editor.modeChanged', $group, mode);

        toggleProductSettingsVisibility($group);
        togglePriceOverrideVisibility($group);
    });

    jQuery(document).ready(function ($) {
        $('.bundle-group').each(function () { toggleProductSettingsVisibility($(this)); });
    });

    // --- RENDER TABELLA ---
    function renderProductSettings($group) {
        const $settingsContainer = $group.find('.stakko-product-settings-list');
        const $select = $group.find('select.wc-product-search');
        const selectedData = $select.select2('data') || [];
        const groupIndex = $group.attr('data-group-index');
        const currentIds = selectedData.map(p => p.id.toString());

        $settingsContainer.find('.stakko-product-setting-row').each(function () {
            if (!currentIds.includes($(this).attr('data-product-id'))) $(this).remove();
        });

        selectedData.forEach(function (product) {
            const pid = product.id.toString();
            if ($settingsContainer.find(`.stakko-product-setting-row[data-product-id="${pid}"]`).length === 0) {
                let imageUrl = product.image_url;
                if (!imageUrl) {
                    const $opt = $select.find(`option[value="${pid}"]`);
                    imageUrl = $opt.data('image-url');
                }
                if (!imageUrl && typeof wc_enhanced_select_params !== 'undefined') {
                    imageUrl = wc_enhanced_select_params.ajax_url.replace('/admin-ajax.php', '/images/placeholder.png');
                }

                // Filtro 'stakko.editor.productRowInputs' (inputs, { $group, groupIndex, pid, product }):
                // elenco di frammenti HTML (già escapati) dentro .stakko-row-inputs, nell'ordine di
                // visualizzazione. La Pro aggiunge Min, Step, Q.tà fissa, Prezzo ed Extra.
                const rowInputs = wp.hooks.applyFilters('stakko.editor.productRowInputs', [], { $group, groupIndex, pid, product });

                const rowHtml = `
                    <div class="stakko-product-setting-row" data-product-id="${pid}">
                        <div class="stakko-row-sort-handle" title="${escHtml(__('Drag to reorder', 'stakko-bundle'))}">☰</div>
                        <div class="stakko-row-thumb"><img src="${escHtml(imageUrl)}" width="40"></div>
                        <div class="stakko-row-name"><strong>${escHtml(product.text)}</strong><br><small>${escHtml(__('ID:', 'stakko-bundle'))} ${pid}</small></div>
                        <div class="stakko-row-inputs">
                            ${rowInputs.join('\n                            ')}
                        </div>
                        <div class="stakko-row-actions"><button type="button" class="stakko-remove-product-row">&times;</button></div>
                    </div>`;
                $settingsContainer.append(rowHtml);
            }
        });

        if (currentIds.length === 0) $settingsContainer.empty().append($('<p style="padding:10px; color:#666;"></p>').text(__('Search for and select products above.', 'stakko-bundle')));
        toggleProductSettingsVisibility($group);
        initProductRowSorting($group);
    }

    // --- ORDINAMENTO PRODOTTI NEL GRUPPO ---
    // L'ordine di salvataggio (e di visualizzazione nel frontend) segue l'ordine
    // delle <option> nella select nascosta: dopo il drag riallineiamo le option
    // all'ordine delle righe.
    function syncProductOrderFromRows($group) {
        const $select = $group.find('select.wc-product-search');
        $group.find('.stakko-product-setting-row').each(function () {
            const $opt = $select.find(`option[value="${$(this).attr('data-product-id')}"]`);
            if ($opt.length) $select.append($opt);
        });
        // Aggiorna solo la UI di select2 senza scatenare il listener 'change' dell'app
        $select.trigger('change.select2');
    }

    function initProductRowSorting($group) {
        const $list = $group.find('.stakko-product-settings-list');
        if ($list.data('ui-sortable')) { $list.sortable('refresh'); return; }
        $list.sortable({
            items: '.stakko-product-setting-row',
            handle: '.stakko-row-sort-handle',
            axis: 'y',
            placeholder: 'stakko-row-sort-placeholder',
            forcePlaceholderSize: true,
            update: function () { syncProductOrderFromRows($group); }
        });
    }

    function initEnhancedSelect($target) {
        $target.each(function () {
            if ($(this).hasClass('select2-hidden-accessible')) $(this).select2('destroy');
            var $element = $(this);
            var ajaxUrl = (typeof wc_enhanced_select_params !== 'undefined') ? wc_enhanced_select_params.ajax_url : ajaxurl;

            $element.select2({
                allowClear: false,
                placeholder: $(this).data('placeholder'),
                minimumInputLength: 3,
                closeOnSelect: false,
                escapeMarkup: markup => markup,
                templateResult: formatProduct,
                templateSelection: formatProductSelection,
                ajax: {
                    url: ajaxUrl,
                    dataType: 'json',
                    delay: 250,
                    data: params => ({
                        term: params.term,
                        action: 'stakko_custom_product_search',
                        security: (typeof wc_enhanced_select_params !== 'undefined') ? wc_enhanced_select_params.search_products_nonce : '',
                        exclude: $element.attr('data-exclude') || ''
                    }),
                    processResults: data => ({ results: data }),
                    cache: true
                },
                language: {
                    errorLoading: function () { return escHtml(__('The results could not be loaded.', 'stakko-bundle')); },
                    searching: function () { return escHtml(__('Searching…', 'stakko-bundle')); },
                    noResults: function () { return escHtml(__('No products found.', 'stakko-bundle')); }
                }
            });

            $element.on('select2:open', function () {
                $('.select2-container--open .select2-search__field').off('keydown.stakko').on('keydown.stakko', function (e) {
                    if (e.which === 8 && $(this).val().length === 0) { e.stopImmediatePropagation(); e.stopPropagation(); return false; }
                });
                $('.select2-container--open').addClass('stakko-select2-open');
            });
            $element.addClass('enhanced');
        });
    }

    function updateProductExclusions() {
        const allSelectedIds = Array.from($groupsContainer.find('select.wc-product-search option:selected')).map(el => el.value);
        $groupsContainer.find('select.wc-product-search').attr('data-exclude', allSelectedIds.join(','));
    }

    function reindexGroups() {
        $groupsContainer.find('.bundle-group').each(function (newIndex) {
            $(this).attr('data-group-index', newIndex);
            $(this).find('[name]').each(function () {
                this.name = this.name.replace(/_stakko_groups\[\d+\]/, `_stakko_groups[${newIndex}]`);
            });
        });
    }

    function getGroupHtml(groupIndex, data = {}) {
        const title = data.title || '';
        const min_qty = data.min_qty || 1; const max_qty = data.max_qty || 0;
        const selectionModes = getSelectionModes(groupIndex, data);
        // Una modalità non disponibile (a quantità senza la Pro) si mostra come multipla, come la usa il negozio
        const selection_mode = selectionModes.some(m => m.value === data.selection_mode) ? data.selection_mode : 'multiple';
        const is_required = data.is_required === 'no' ? '' : 'checked';
        const products = data.products || [];
        const showMultipleRules = getMultipleRuleModes().includes(selection_mode);
        // Senza la Pro: dati Pro del gruppo salvato, rimandati al salvataggio per non perderli
        const proDataHtml = data.stakko_pro_data ? `<input type="hidden" name="_stakko_groups[${groupIndex}][stakko_pro_data]" value="${escHtml(data.stakko_pro_data)}">` : '';

        const modeOptionsHtml = selectionModes
            .map(m => `<option value="${escHtml(m.value)}" ${selection_mode === m.value ? 'selected' : ''}>${escHtml(m.label)}</option>`)
            .join('\n                            ');

        let optionsHtml = ''; let preloadHtml = '';
        if (products.length > 0) {
            products.forEach(p => {
                optionsHtml += `<option value="${p.id}" data-image-url="${escHtml(p.image_url)}" selected="selected">${escHtml(p.text)}</option>`;
                // Filtro 'stakko.editor.productPreloadHtml' (html, product, groupIndex, data): dati nascosti
                // di un prodotto letti da renderProductSettings (la Pro salva qui le impostazioni per prodotto).
                preloadHtml += wp.hooks.applyFilters('stakko.editor.productPreloadHtml', '', p, groupIndex, data);
            });
        }

        // Filtro 'stakko.editor.groupRuleFields' (fields, groupIndex, data): campi della sezione
        // "Regole generali" dopo la modalità, nell'ordine di visualizzazione (HTML già escapato).
        // La Pro aggiunge totale esatto, prezzo del gruppo, colonne e visualizzazione prezzi.
        const ruleFields = wp.hooks.applyFilters('stakko.editor.groupRuleFields', [
            `<p class="form-field half-width rule-field rule-multiple" style="display:${showMultipleRules ? 'block' : 'none'}"><label>${escHtml(__('Min qty', 'stakko-bundle'))}</label><input type="number" name="_stakko_groups[${groupIndex}][min_qty]" value="${escHtml(min_qty)}" min="0"></p>`,
            `<p class="form-field half-width rule-field rule-multiple" style="display:${showMultipleRules ? 'block' : 'none'}"><label>${escHtml(__('Max qty', 'stakko-bundle'))}</label><input type="number" name="_stakko_groups[${groupIndex}][max_qty]" value="${escHtml(max_qty)}" min="0"></p>`
        ], groupIndex, data);

        // Filtro 'stakko.editor.groupSections' (sections, groupIndex, data): sezioni aggiunte in fondo
        // al contenuto del gruppo, dopo "Regole generali" (la Pro aggiunge la Personalizzazione).
        const sections = wp.hooks.applyFilters('stakko.editor.groupSections', [], groupIndex, data);

        return `
        <div class="bundle-group options_group" data-group-index="${groupIndex}">
            <div class="group-header"><span class="sort-handle">☰</span><h3 class="group-title">${escHtml(title || __('New group', 'stakko-bundle'))}</h3><button type="button" class="button remove-group">X</button></div>
            <div class="group-content">
                <p class="form-field"><label>${escHtml(__('Group title', 'stakko-bundle'))}</label><input type="text" class="group-title-input" name="_stakko_groups[${groupIndex}][title]" value="${escHtml(title)}"></p>
                ${proDataHtml}

                <div class="stakko-products-section">
                    <label class="label-aggiungi-prodotti">${escHtml(__('Search and add products', 'stakko-bundle'))}</label>
                    <select class="wc-product-search" multiple="multiple" style="width: 100%;" name="_stakko_groups[${groupIndex}][products][]" data-placeholder="${escHtml(__('Type here to search…', 'stakko-bundle'))}">${optionsHtml}</select>
                    ${preloadHtml}
                    <div class="stakko-product-settings-list"></div>
                </div>

                <hr/><h4>${escHtml(__('General rules', 'stakko-bundle'))}</h4>
                <div style="display:flex; flex-wrap:wrap; gap:10px;">
                    <p class="form-field"><label><input type="checkbox" name="_stakko_groups[${groupIndex}][is_required]" value="yes" ${is_required}> ${escHtml(__('Required', 'stakko-bundle'))}</label></p>
                    <p class="form-field"><label>${escHtml(__('Mode:', 'stakko-bundle'))}</label>
                        <select class="selection-mode-select" name="_stakko_groups[${groupIndex}][selection_mode]">
                            ${modeOptionsHtml}
                        </select>
                    </p>
                    ${ruleFields.join('\n                    ')}
                </div>
                ${sections.join('\n                ')}
            </div>
        </div>`;
    }

    // --- EVENTS ---
    function gestisciVisibilitaGenerale() {
        const productType = $('#product-type').val();
        if (productType !== 'stakko_bundle') { $('.bundle_price_field_wrapper, .stakko-signature').hide(); return; }
        $('.pricing.show_if_simple').addClass('show_if_stakko_bundle').show();
        // Tab Spedizione visibile: serve per peso/dimensioni/classe usati da "Spedizione Bundle"
        $('li.shipping_options').addClass('show_if_stakko_bundle').show();
        const tipoPrezzo = $('#_stakko_pricing_type').val();
        $('.bundle_price_calculated_field').toggle(tipoPrezzo === 'calculated');
        $('.bundle_price_fixed_field').toggle(tipoPrezzo !== 'calculated');
        $('.stakko-signature').show();
    }

    $('body').on('change', '#product-type, #_stakko_pricing_type', gestisciVisibilitaGenerale);
    gestisciVisibilitaGenerale();

    if (typeof stakko_bundle_data !== 'undefined' && stakko_bundle_data.groups.length > 0) {
        stakko_bundle_data.groups.forEach((group, index) => $groupsContainer.append(getGroupHtml(index, group)));
    }

    initEnhancedSelect($('.wc-product-search'));

    $('.bundle-group').each(function () {
        const $group = $(this);
        renderProductSettings($group);
        toggleProductSettingsVisibility($group);
        togglePriceOverrideVisibility($group);
    });

    updateProductExclusions();

    $('.bundle-group:not(:first)').addClass('closed').find('.group-content').hide();

    $groupsContainer.on('click', '.group-header', function (e) {
        if ($(e.target).closest('.sort-handle, .remove-group, .button, input, select').length) return;
        e.preventDefault();
        const $group = $(this).closest('.bundle-group');
        const $content = $group.find('.group-content');
        if ($group.hasClass('closed')) { $group.removeClass('closed'); $content.stop(true, true).slideDown(250); }
        else { $group.addClass('closed'); $content.stop(true, true).slideUp(250); }
    });

    $('#add_bundle_group').on('click', function () {
        const newIndex = $groupsContainer.find('.bundle-group').length;
        const $newGroup = $(getGroupHtml(newIndex));
        $groupsContainer.append($newGroup);
        initEnhancedSelect($newGroup.find('select.wc-product-search'));

        renderProductSettings($newGroup);
        toggleProductSettingsVisibility($newGroup);
        togglePriceOverrideVisibility($newGroup);

        updateProductExclusions();
        $(document).trigger('stakko_group_added', [$newGroup]);
    });

    $('#expand_all_groups').on('click', function () { $('.bundle-group.closed').removeClass('closed').find('.group-content').slideDown(300); });
    $('#collapse_all_groups').on('click', function () { $('.bundle-group:not(.closed)').addClass('closed').find('.group-content').slideUp(300); });

    $groupsContainer.on('click', '.remove-group', function () { if (confirm(__('Remove this group?', 'stakko-bundle'))) { $(this).closest('.bundle-group').remove(); reindexGroups(); updateProductExclusions(); } });

    $groupsContainer.on('change', 'select.wc-product-search', function () {
        const $group = $(this).closest('.bundle-group');
        renderProductSettings($group);
        updateProductExclusions();
    });

    $groupsContainer.on('click', '.stakko-remove-product-row', function () {
        const $row = $(this).closest('.stakko-product-setting-row');
        const pid = $row.attr('data-product-id');
        const $select = $row.closest('.bundle-group').find('select.wc-product-search');
        let selected = $select.val() || [];
        selected = selected.filter(id => id !== pid);
        $select.val(selected).trigger('change');
    });

    $groupsContainer.on('keyup', '.group-title-input', function () { $(this).closest('.bundle-group').find('.group-title').text($(this).val() || __('New group', 'stakko-bundle')); });

    $groupsContainer.sortable({ handle: '.sort-handle', update: () => { reindexGroups(); updateProductExclusions(); } });

    $('head').append(`<style>.stakko-select2-loading { padding: 10px; text-align: center; color: #666; } .stakko-select2-open .select2-dropdown { border-color: #0073aa; box-shadow: 0 4px 10px rgba(0,0,0,0.1); }</style>`);
});