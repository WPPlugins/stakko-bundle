/*
 * asset/frontend.js - Versione 2.8.2
 * Author: Gianfranco Greco con Codice Sorgente
 * Copyright (c) 2025 Gianfranco Greco
 * Licensed under the GNU GPL v2 or later: https://www.gnu.org/licenses/gpl-2.0.html
*/

jQuery(document).ready(function ($) {
    const { __, _n, sprintf } = wp.i18n;
    const $bundleForm = $('.stakko-bundle-form');
    const ALL_UNAVAILABLE_MSG = __('None of the products in this group is currently available.', 'stakko-bundle');

    // Punti di aggancio (wp.hooks) per le funzioni aggiuntive: i nomi iniziano con 'stakko.configurator.'.
    // Nel carrello lo script può essere caricato senza wp-hooks: in quel caso i filtri restituiscono il valore predefinito.
    const hooks = (window.wp && window.wp.hooks) ? window.wp.hooks : null;
    const applyFilters = function (name, value, ...args) { return hooks ? hooks.applyFilters(name, value, ...args) : value; };
    const doAction = function (name, ...args) { if (hooks) hooks.doAction(name, ...args); };

    // =========================================================================
    // 0. INIT CRITICO
    // =========================================================================
    $('.stakko-gallery-wrapper').each(function () {
        if ($(this).find('.stakko-thumbnail-image.active').length === 0) {
            $(this).find('.stakko-thumbnail-image').first().addClass('active');
        }
    });

    // =========================================================================
    // 1. SMART SELECT
    // =========================================================================
    function initSmartSelect() {
        $('.stakko-bundle-group').each(function () {
            const $group = $(this);
            const isRequired = $group.data('is-required');
            const mode = $group.data('selection-mode');

            // Gruppo con tutti i prodotti esauriti: avviso visibile subito, non solo dopo il clic sul pulsante
            const $items = $group.find('.stakko-product-item');
            if ($items.length > 0 && $items.not('.stakko-out-of-stock').length === 0 && $group.find('.stakko-group-stock-notice').length === 0) {
                const $notice = $('<div class="stakko-group-stock-notice" role="status"></div>').text(ALL_UNAVAILABLE_MSG);
                const $title = $group.find('.stakko-group-title').first();
                if ($title.length) $notice.insertAfter($title); else $group.prepend($notice);
            }

            if (isRequired && (mode === 'single' || mode === 'multiple')) {
                // I prodotti esauriti hanno l'input disabilitato: non contano per la selezione automatica
                const $inputs = $group.find('input[type="radio"], input[type="checkbox"]').not(':disabled');
                if ($inputs.length === 1) {
                    const $input = $inputs.first();
                    if (!$input.is(':checked')) {
                        $input.prop('checked', true).trigger('change');
                    }
                }
            }
        });
    }

    // =========================================================================
    // 2. GESTIONE CARRELLO
    // =========================================================================
    function groupCartItems() {
        if ($('table.cart, .shop_table.cart').length === 0) return;
        $('tr.cart_item').removeClass('stakko-group-start stakko-group-middle stakko-group-end stakko-group-single');

        let prevBundleId = null;
        let $rows = $('tr.cart_item');

        $rows.each(function (index) {
            const $row = $(this);
            const $info = $row.find('.stakko-cart-bundle-info');
            const currentBundleId = $info.length ? $info.data('stakko-bundle-id') : null;

            if (currentBundleId) {
                if (currentBundleId === prevBundleId) {
                    $info.find('.stakko-bundle-label, .stakko-edit-bundle-link').hide();
                }
                const nextRow = $rows.eq(index + 1);
                const nextInfo = nextRow.find('.stakko-cart-bundle-info');
                const nextBundleId = nextInfo.length ? nextInfo.data('stakko-bundle-id') : null;
                const isStart = currentBundleId !== prevBundleId;
                const isEnd = currentBundleId !== nextBundleId;

                if (isStart && isEnd) $row.addClass('stakko-group-single');
                else if (isStart) $row.addClass('stakko-group-start');
                else if (isEnd) $row.addClass('stakko-group-end');
                else $row.addClass('stakko-group-middle');
            }
            prevBundleId = currentBundleId;
        });
    }
    groupCartItems();
    $(document.body).on('updated_cart_totals', groupCartItems);

    // "Elimina bundle" nel carrello classico (nel carrello a blocchi lo gestisce frontend-blocks-cart.js)
    $(document.body).on('click', 'a.stakko-remove-bundle-link', function (e) {
        if (!confirm($(this).data('confirm') || __('Remove the whole bundle from the cart?', 'stakko-bundle'))) {
            e.preventDefault(); e.stopImmediatePropagation(); return false;
        }
    });

    $(document.body).on('click', '.remove', function (e) {
        const $row = $(this).closest('tr.cart_item');
        const $info = $row.find('.stakko-cart-bundle-info').length ? $row.find('.stakko-cart-bundle-info') : $(this).closest('.cart_item').find('.stakko-cart-bundle-info');
        if ($info.length > 0) {
            if (!confirm(__('Removing this item will remove the whole bundle from the cart. Do you want to continue?', 'stakko-bundle'))) {
                e.preventDefault(); e.stopImmediatePropagation(); return false;
            }
        }
    });

    if ($bundleForm.length === 0) return;

    // Ogni form bundle nella pagina ha il suo stato: $bundleForm qui sotto è solo il form corrente
    $bundleForm.each(function (formIndex) {
        const $bundleForm = $(this);
        const $addToCartButton = $bundleForm.find('.single_add_to_cart_button');
        // Il template stampa i messaggi subito prima del form (l'id si ripete se i form sono più di uno)
        let $messagesContainer = $bundleForm.prevAll('#stakko-ajax-messages').first();
        if ($messagesContainer.length === 0) $messagesContainer = $('#stakko-ajax-messages').first();
        // Nel template il pulsante parte "disabled" (senza JS non deve inviare nulla): da qui in poi
        // prop('disabled') indica solo l'invio in corso, lo stato "bundle incompleto" è una classe
        $addToCartButton.prop('disabled', false);
        $bundleForm.find('.stakko-mobile-submit-btn').prop('disabled', false);
        let validationAttempted = false;

        // Contesto del form passato a ogni punto di aggancio: il form e le funzioni comuni da riusare
        // (ogni form della pagina ha il suo contesto, come il suo stato)
        const configurator = {
            $form: $bundleForm,
            formIndex: formIndex,
            parseDataPrice: parseDataPrice,
            parsePriceFromElement: parsePriceFromElement,
            formatPriceValue: formatPriceValue,
            getSelectedVariationPrice: getSelectedVariationPrice,
            updateBundleState: updateBundleState,
            updateBundlePrice: updateBundlePrice
        };

        // =========================================================================
        // 3. LOGICA AGGIUNTA AL CARRELLO
        // =========================================================================
        $bundleForm.on('click', '.stakko-mobile-submit-btn', function (e) {
            e.preventDefault();
            if (!$(this).is(':disabled')) {
                $bundleForm.trigger('submit');
            }
        });

        $bundleForm.on('submit', function (e) {
            e.preventDefault();
            if ($addToCartButton.is(':disabled')) return;
            if (getIncompleteGroups().length > 0) {
                showMissingFeedback();
                return;
            }
            $addToCartButton.prop('disabled', true).text(__('Processing…', 'stakko-bundle'));
            $messagesContainer.slideUp().empty();

            $.ajax({
                type: 'POST',
                url: stakko_params.ajax_url,
                // Campi del form come campi POST veri (il server legge solo quelli previsti)
                data: $(this).serialize() + '&' + $.param({ action: 'stakko_add_bundle_to_cart', security: stakko_params.nonce }),
                success: function (response) {
                    if (response.success) {
                        $messagesContainer.html('<div class="woocommerce-message">' + response.data.message + '</div>').slideDown();
                        setTimeout(function () { window.location.href = response.data.cart_url; }, 1000);
                    } else {
                        let errorsHtml = '';
                        response.data.messages.forEach(function (msg) { errorsHtml += '<li>' + msg + '</li>'; });
                        $messagesContainer.html('<ul class="woocommerce-error" role="alert">' + errorsHtml + '</ul>').slideDown();
                        $addToCartButton.prop('disabled', false).text($addToCartButton.data('original-text'));
                    }
                },
                error: function () {
                    $messagesContainer.empty().append(
                        $('<ul class="woocommerce-error" role="alert"></ul>').append($('<li></li>').text(__('A critical error occurred. Please try again.', 'stakko-bundle')))
                    ).slideDown();
                    $addToCartButton.prop('disabled', false).text($addToCartButton.data('original-text'));
                }
            });
        });

        // =========================================================================
        // 4. FUNZIONI DI VALIDAZIONE
        // =========================================================================
        function areVariationsComplete($productItem) {
            let isComplete = true;
            if ($productItem.find('.stakko-variation-container').length > 0) {
                $productItem.find('.stakko-variation-container:visible select.stakko-variation-select').each(function () {
                    if ($(this).val() === '') isComplete = false;
                });
            }
            // Filtro stakko.configurator.variationsComplete: le funzioni aggiuntive controllano altre scelte di variazione del prodotto
            return applyFilters('stakko.configurator.variationsComplete', isComplete, $productItem, configurator);
        }

        // Restituisce '' se il gruppo è completo, altrimenti cosa manca (testo mostrato al cliente)
        function getGroupIssue($group) {
            const mode = $group.data('selection-mode');
            const isRequired = $group.data('is-required');
            const $groupItems = $group.find('.stakko-product-item');
            if (isRequired && $groupItems.length > 0 && $groupItems.not('.stakko-out-of-stock').length === 0) {
                return ALL_UNAVAILABLE_MSG;
            }
            const itemIssue = function ($productItem) {
                if (!areVariationsComplete($productItem)) return __('Choose the options for the selected product.', 'stakko-bundle');
                // Filtro stakko.configurator.itemIssue: cosa manca ancora al prodotto scelto ('' = niente), dopo le variazioni
                return applyFilters('stakko.configurator.itemIssue', '', $productItem, $group, configurator);
            };
            switch (mode) {
                case 'single': {
                    const $radio = $group.find('input[type="radio"]:checked');
                    if ($radio.length > 0) return itemIssue($radio.closest('.stakko-product-item'));
                    return isRequired ? __('Choose a product.', 'stakko-bundle') : '';
                }
                case 'multiple': {
                    const min = $group.data('min-qty');
                    const max = $group.data('max-qty');
                    const $checkboxes = $group.find('input[type="checkbox"]:checked');
                    const count = $checkboxes.length;
                    if (count === 0 && !isRequired) return '';
                    if (count < min) {
                        if (min === 1) return __('Choose at least one product.', 'stakko-bundle');
                        return sprintf(
                            /* translators: 1: minimum number of products, 2: number of products chosen so far. */
                            _n('Choose at least %1$d product (you have chosen %2$d).', 'Choose at least %1$d products (you have chosen %2$d).', min, 'stakko-bundle'),
                            min,
                            count
                        );
                    }
                    if (max !== 0 && count > max) {
                        return sprintf(
                            /* translators: 1: maximum number of products, 2: number of products chosen so far. */
                            _n('You can choose at most %1$d product (you have chosen %2$d).', 'You can choose at most %1$d products (you have chosen %2$d).', max, 'stakko-bundle'),
                            max,
                            count
                        );
                    }
                    let issue = '';
                    $checkboxes.each(function () {
                        issue = itemIssue($(this).closest('.stakko-product-item'));
                        return issue === '';
                    });
                    return issue;
                }
            }
            // Filtro stakko.configurator.groupIssue: cosa manca nei gruppi con altre modalità di scelta
            // (null = modalità sconosciuta). itemIssue controlla un prodotto scelto (variazioni e altro).
            const groupIssue = applyFilters('stakko.configurator.groupIssue', null, $group, { mode: mode, isRequired: isRequired, itemIssue: itemIssue }, configurator);
            if (groupIssue !== null && groupIssue !== undefined) return groupIssue;
            return __('Complete this group.', 'stakko-bundle');
        }

        function validateGroup($group) {
            return getGroupIssue($group) === '';
        }

        // =========================================================================
        // 4b. COSA MANCA: messaggio nel gruppo, elenco sotto il pulsante, scroll
        // =========================================================================
        function getIncompleteGroups() {
            const incomplete = [];
            $bundleForm.find('.stakko-bundle-group').each(function (index) {
                const $group = $(this);
                const issue = getGroupIssue($group);
                if (issue) {
                    const title = $group.find('.stakko-group-title').first().clone().children().remove().end().text().trim();
                    incomplete.push({
                        $group: $group,
                        issue: issue,
                        title: title || sprintf(
                            /* translators: %d: group position in the bundle (1, 2, 3…). */
                            __('Group %d', 'stakko-bundle'),
                            index + 1
                        )
                    });
                }
            });
            return incomplete;
        }

        function renderMissingFeedback(incomplete) {
            $bundleForm.find('.stakko-bundle-group').each(function () {
                const $group = $(this);
                const found = incomplete.find(function (item) { return item.$group.is($group); });
                let $issue = $group.find('.stakko-group-issue').first();
                if (!found) {
                    $issue.remove();
                    return;
                }
                if ($issue.length === 0) {
                    $issue = $('<div class="stakko-group-issue" role="status" tabindex="-1"></div>');
                    const $title = $group.find('.stakko-group-title').first();
                    if ($title.length) $issue.insertAfter($title); else $group.prepend($issue);
                }
                $issue.text(found.issue);
            });

            let $summary = $bundleForm.find('.stakko-missing-summary');
            if (incomplete.length === 0) {
                $summary.remove();
                return;
            }
            if ($summary.length === 0) {
                $summary = $('<div class="stakko-missing-summary" aria-live="polite"></div>').insertAfter($addToCartButton);
            }
            const $list = $('<ul></ul>');
            incomplete.forEach(function (item) {
                const $link = $('<a href="#"></a>').text(item.title).on('click', function (e) {
                    e.preventDefault();
                    focusGroup(item.$group);
                });
                $list.append($('<li></li>').append($link));
            });
            $summary.empty().append($('<p></p>').text(__('To continue, complete:', 'stakko-bundle')), $list);
        }

        function focusGroup($group) {
            const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            $('html, body').stop().animate({ scrollTop: Math.max(0, $group.offset().top - 100) }, reduceMotion ? 0 : 400).promise().done(function () {
                $group.removeClass('stakko-group-attention');
                void $group[0].offsetWidth; // riavvia l'animazione se si clicca di nuovo
                $group.addClass('stakko-group-attention');
                setTimeout(function () { $group.removeClass('stakko-group-attention'); }, 1600);
                // Il focus sul messaggio lo fa leggere anche agli screen reader
                const $issue = $group.find('.stakko-group-issue').first();
                if ($issue.length) $issue[0].focus({ preventScroll: true });
            });
        }

        function showMissingFeedback() {
            const incomplete = getIncompleteGroups();
            if (incomplete.length === 0) return;
            validationAttempted = true;
            renderMissingFeedback(incomplete);
            focusGroup(incomplete[0].$group);
        }

        function getCurrentQty($group) {
            let qty = 0; const mode = $group.data('selection-mode');
            if (mode === 'single' || mode === 'multiple') qty = $group.find('input[type="radio"]:checked, input[type="checkbox"]:checked').length;
            // Filtro stakko.configurator.groupSelectedQty: pezzi scelti nei gruppi con altre modalità di scelta
            else qty = applyFilters('stakko.configurator.groupSelectedQty', 0, $group, mode, configurator);
            return qty;
        }

        // Funzioni esposte (es. frontend-modern.js): quelle del primo form, il form principale della pagina
        if (formIndex === 0) {
            window.stakko_validateGroup = validateGroup;
            window.stakko_updateBundleState = updateBundleState;
            window.stakko_updateBundlePrice = updateBundlePrice;
        }

        // =========================================================================
        // 5. CALCOLO PREZZO (FIXED)
        // =========================================================================
        function getPricingConfig() {
            const formPricing = $bundleForm.first().data('pricing');
            if (formPricing && typeof formPricing === 'object') {
                return formPricing;
            }
            if (typeof stakko_params !== 'undefined' && stakko_params.pricing) {
                return stakko_params.pricing;
            }
            return null;
        }

        function getVariationPrice(productId, attributes, callback) {
            $.ajax({
                url: stakko_params.ajax_url, type: 'POST',
                data: { action: 'stakko_get_variation_price', product_id: productId, attributes: attributes, security: stakko_params.nonce },
                success: function (response) { if (response.success) callback(response.data.price); else callback(0); },
                error: function () { callback(0); }
            });
        }

        // Helper per pulire stringhe prezzo provenienti da attributi data (che potrebbero avere virgole)
        function parseDataPrice(value) {
            if (value === undefined || value === null || value === '') return 0;
            if (typeof value === 'number') return isNaN(value) ? 0 : value;
            const clean = value.toString().replace(',', '.').replace(/[^0-9.-]/g, '');
            return parseFloat(clean) || 0;
        }

        function parsePriceFromElement($element, $item) {
            if ($element && $element.length > 0) {
                let $priceNode = $element.find('ins .woocommerce-Price-amount').first();
                if ($priceNode.length === 0) {
                    $priceNode = $element.find('.woocommerce-Price-amount').not('.woocommerce-price-suffix .woocommerce-Price-amount').last(); // esclude il suffisso tipo "IVA esclusa"
                }
                if ($priceNode.length === 0) {
                    $priceNode = $element.find('ins').length > 0 ? $element.find('ins').first() : $element;
                }
                const pricing = getPricingConfig() || {};
                const thousandSep = pricing.thousand_separator || '';
                const decimalSep = pricing.decimal_separator || ',';
                let text = $priceNode.clone().find('.woocommerce-price-suffix, small').remove().end().text() || '';
                if (thousandSep) {
                    text = text.split(thousandSep).join('');
                }
                if (decimalSep && decimalSep !== '.') {
                    text = text.split(decimalSep).join('.');
                }
                const clean = text.replace(/[^0-9.-]/g, '').trim();
                const parsed = parseFloat(clean);
                if (!isNaN(parsed) && parsed > 0) {
                    return parsed;
                }
            }
            if ($item && $item.length > 0) {
                const fallback = parseDataPrice($item.attr('data-base-price'));
                if (fallback > 0) return fallback;
            }
            return 0;
        }

        function formatPriceValue(amount) {
            const pricing = getPricingConfig() || {};
            const decimalSep = pricing.decimal_separator || ',';
            const currencySymbol = pricing.currency_symbol || '€';
            const currencyPos = pricing.currency_position || 'right';
            let formatted = (parseFloat(amount) || 0).toFixed(2).replace('.', decimalSep);
            if (currencyPos === 'left_space') formatted = currencySymbol + ' ' + formatted;
            else if (currencyPos.includes('left')) formatted = currencySymbol + formatted;
            else if (currencyPos === 'right_space') formatted = formatted + ' ' + currencySymbol;
            else formatted = formatted + currencySymbol;
            return formatted;
        }

        function finalizePriceCalculation(totalPrice, extraSurchargeTotal = 0) {
            const pricing = getPricingConfig();
            if (!pricing) return;
            let finalPrice = totalPrice;
            const fixedPrice = parseDataPrice(pricing.fixed_price);
            if (pricing.type === 'fixed' && fixedPrice > 0) {
                finalPrice = fixedPrice;
            } else {
                const discPct = parseDataPrice(pricing.discount_percentage);
                const discAmt = parseDataPrice(pricing.discount_amount);
                if (discPct > 0) finalPrice *= (1 - (discPct / 100));
                if (discAmt > 0) finalPrice = Math.max(0, finalPrice - discAmt);
            }
            finalPrice += (parseFloat(extraSurchargeTotal) || 0);
            let formattedPrice = formatPriceValue(finalPrice);
            $bundleForm.find('.stakko-price-value').html(formattedPrice);
            $(document).trigger('stakko_bundle_price_updated', [finalPrice, formattedPrice]);
        }

        // Risolve il prezzo della variazione selezionata nei select di $container,
        // usando il campo '_price' incluso in data-variation-data dal template.
        // Ritorna null se la selezione è incompleta o non matcha nessuna variazione.
        function getSelectedVariationPrice($item, $container) {
            const variationData = $item.data('variation-data');
            if (!variationData || $container.length === 0) return null;
            let selection = {};
            let complete = true;
            $container.find('select.stakko-variation-select').each(function () {
                const val = $(this).val();
                if (!val) { complete = false; return false; }
                selection[$(this).data('attribute-name')] = val;
            });
            if (!complete || Object.keys(selection).length === 0) return null;
            for (const variation of variationData) {
                let isMatch = true;
                for (const attr in selection) {
                    // Attributo vuoto nella variazione = "qualsiasi valore"
                    if (variation[attr] && variation[attr] !== selection[attr]) { isMatch = false; break; }
                }
                if (isMatch && variation._price !== undefined && variation._price !== null && variation._price !== '') {
                    const vPrice = parseDataPrice(variation._price);
                    if (vPrice > 0) return vPrice;
                }
            }
            return null;
        }

        // --- FUNZIONE CRITICA AGGIORNATA ---
        function updateBundlePrice() {
            if (!getPricingConfig()) return;
            let bundleTotal = 0;
            let bundleExtraSurcharge = 0;
            let pendingRequests = 0;

            $bundleForm.find('.stakko-bundle-group').each(function () {
                const $group = $(this);
                const mode = $group.data('selection-mode');

                let groupItemTotal = 0;
                let groupSelectedQty = 0; // FIX: Contatore quantità reale

                $group.find('.stakko-product-item').each(function () {
                    const $item = $(this);
                    const $radio = $item.find('input[type="radio"]');
                    const $checkbox = $item.find('input[type="checkbox"]');
                    let quantity = 0;

                    if ($radio.length > 0 && $radio.is(':checked')) quantity = 1;
                    else if ($checkbox.length > 0 && $checkbox.is(':checked')) quantity = 1;
                    // Filtro stakko.configurator.itemQuantity: quante volte è scelto un prodotto senza radio/checkbox spuntato
                    else quantity = applyFilters('stakko.configurator.itemQuantity', 0, $item, $group, configurator);

                    if (quantity > 0) {
                        groupSelectedQty += quantity; // Incrementa il contatore "prodotti scelti"
                        // Pezzi aggiunti per ogni scelta (quantità predefinita, badge "2x"): come il prezzo nel carrello
                        const pieces = Math.max(1, parseInt($item.attr('data-default-qty'), 10) || 1);

                        // Filtro stakko.configurator.itemPriceAmounts: importi da sommare al gruppo per questo prodotto,
                        // uno dopo l'altro (null = prezzo normale: variazione scelta o prezzo del prodotto)
                        const amounts = applyFilters('stakko.configurator.itemPriceAmounts', null, $item, { quantity: quantity, pieces: pieces, $group: $group }, configurator);
                        if (Array.isArray(amounts)) {
                            amounts.forEach(function (amount) { groupItemTotal += amount; });
                        } else {
                            const basePrice = parsePriceFromElement($item.find('.stakko-product-price'), $item);
                            const variationPrice = getSelectedVariationPrice($item, $item.find('.stakko-variation-container'));
                            groupItemTotal += (variationPrice !== null ? variationPrice : basePrice) * quantity * pieces;
                        }
                    }

                    // Filtro stakko.configurator.itemSurcharge: supplemento del prodotto sommato dopo gli sconti
                    // (chiamato per ogni prodotto, anche non scelto, così chi lo usa può aggiornare i suoi testi)
                    bundleExtraSurcharge += applyFilters('stakko.configurator.itemSurcharge', 0, $item, { quantity: quantity, $group: $group }, configurator);
                });

                // Filtro stakko.configurator.groupTotal: totale del gruppo (es. un prezzo fisso del gruppo quando c'è almeno una scelta)
                bundleTotal += applyFilters('stakko.configurator.groupTotal', groupItemTotal, $group, { mode: mode, selectedQty: groupSelectedQty }, configurator);
            });

            if (pendingRequests === 0) finalizePriceCalculation(bundleTotal, bundleExtraSurcharge);
        }

        function updateBundleState() {
            let isBundleComplete = true;
            $bundleForm.find('.stakko-bundle-group').each(function () {
                const $group = $(this);
                const isGroupValid = validateGroup($group);
                const currentQty = getCurrentQty($group);
                const isRequired = $group.data('is-required');
                if (isGroupValid) {
                    $group.removeClass('stakko-group-incomplete');
                    if (currentQty === 0 && !isRequired) $group.removeClass('stakko-group-complete');
                    else $group.addClass('stakko-group-complete');
                } else {
                    $group.removeClass('stakko-group-complete').addClass('stakko-group-incomplete');
                    isBundleComplete = false;
                }
            });
            // Mai "disabled": un pulsante disabilitato non riceve il clic, e il clic serve a dire cosa manca
            $addToCartButton.add($bundleForm.find('.stakko-mobile-submit-btn'))
                .toggleClass('disabled stakko-is-incomplete', !isBundleComplete)
                .attr('aria-disabled', isBundleComplete ? 'false' : 'true');
            // Dopo il primo tentativo i messaggi seguono le modifiche del cliente e spariscono a gruppo completato
            if (validationAttempted) renderMissingFeedback(getIncompleteGroups());
            updateBundlePrice();
            $(document).trigger('stakko_bundle_state_updated', [isBundleComplete]);
        }

        // =========================================================================
        // 6. EVENTI FORM
        // =========================================================================
        $bundleForm.on('change', '.stakko-variation-select', function () {
            const $changedSelect = $(this);
            const $productItem = $changedSelect.closest('.stakko-product-item');
            const variationData = $productItem.data('variation-data');
            if (!variationData) { updateBundleState(); return; }
            // Filtro stakko.configurator.variationScope: dove cercare gli altri select della stessa scelta
            const $selectContainer = $changedSelect.closest(applyFilters('stakko.configurator.variationScope', '.stakko-variation-container', configurator));
            const $allSelects = $selectContainer.find('.stakko-variation-select');
            let currentSelection = {};
            $allSelects.each(function () { const val = $(this).val(); if (val) currentSelection[$(this).data('attribute-name')] = val; });
            $allSelects.not($changedSelect).each(function () {
                const $currentSelect = $(this);
                const attributeName = $currentSelect.data('attribute-name');
                $currentSelect.find('option:gt(0)').prop('disabled', true).hide();
                const possibleOptions = new Set();
                variationData.forEach(function (variation) {
                    let isMatch = true;
                    for (const attr in currentSelection) { if (attr !== attributeName && variation[attr] && variation[attr] !== currentSelection[attr]) { isMatch = false; break; } }
                    if (isMatch && variation[attributeName]) possibleOptions.add(variation[attributeName]);
                });
                $currentSelect.find('option').each(function () { if (possibleOptions.has($(this).val())) { $(this).prop('disabled', false).show(); } });
                if ($currentSelect.find('option:selected').is(':disabled')) $currentSelect.val('');
            });
            updateBundleState();
        });

        $bundleForm.on('change', 'input[type="radio"], input[type="checkbox"]', function () {
            const $input = $(this);
            const $productItem = $input.closest('.stakko-product-item');
            const $variationContainer = $productItem.find('.stakko-variation-container');
            if ($input.is('[type="radio"]')) {
                const $otherProductItems = $input.closest('.stakko-group-products').find('.stakko-product-item').not($productItem);
                $otherProductItems.removeClass('selected');
                $otherProductItems.find('.stakko-variation-container').slideUp().find('select').prop('disabled', true);
                // Azione stakko.configurator.itemsDeselected: i prodotti del gruppo non più scelti (scelta singola), per nascondere i loro campi
                doAction('stakko.configurator.itemsDeselected', $otherProductItems, $productItem, configurator);
            }
            const isChecked = $input.is(':checked');
            if (isChecked) {
                $productItem.addClass('selected');
                $variationContainer.slideDown().find('select').prop('disabled', false).first().trigger('change');
            } else {
                $productItem.removeClass('selected');
                $variationContainer.slideUp().find('select').prop('disabled', true);
            }
            // Azione stakko.configurator.itemToggled: prodotto scelto (true) o tolto (false), prima di aggiornare lo stato
            doAction('stakko.configurator.itemToggled', $productItem, isChecked, configurator);
            updateBundleState();
        });

        // Azione stakko.configurator.init: form pronto, le funzioni aggiuntive collegano qui i loro eventi
        doAction('stakko.configurator.init', configurator);

        $addToCartButton.data('original-text', $addToCartButton.text());

        // 7. EDIT MODE
        function initEditMode() {
            // La modifica dal carrello riguarda il bundle della pagina: il primo form
            if (formIndex > 0 || typeof stakko_params.edit_mode === 'undefined' || !stakko_params.edit_mode.active) { updateBundleState(); return; }
            const config = stakko_params.edit_mode.config;
            const bundleId = stakko_params.edit_mode.bundle_id;
            if (!$bundleForm.find('input[name="stakko_update_bundle_id"]').length) $bundleForm.append('<input type="hidden" name="stakko_update_bundle_id" value="' + bundleId + '">');
            $addToCartButton.text(__('Update bundle', 'stakko-bundle'));
            $addToCartButton.data('original-text', __('Update bundle', 'stakko-bundle'));

            function waitForAndPopulate($container, attributes, attempt = 1) {
                if (attempt > 15) return;
                const $selects = $container.find('select');
                if ($selects.length === 0 && Object.keys(attributes).length > 0) { setTimeout(() => waitForAndPopulate($container, attributes, attempt + 1), 200); return; }
                $.each(attributes, function (key, value) {
                    let attrName = key.startsWith('attribute_') ? key : 'attribute_' + key;
                    let $select = $container.find('select[data-attribute-name="' + attrName + '"]');
                    if (!$select.length) $select = $container.find('select[name*="[' + attrName + ']"]');
                    if ($select.length) {
                        $select.prop('disabled', false).val(value);
                        // Variante nel frattempo esaurita: niente preselezione, il cliente ne sceglie un'altra
                        if ($select.find('option:selected').is(':disabled')) $select.val('');
                        $select.trigger('change');
                    }
                });
            }
            $.each(config, function (groupIndex, selections) {
                const $group = $bundleForm.find('.stakko-bundle-group[data-group-index="' + groupIndex + '"]');
                if (!$group.length) return;
                const itemCounts = {};
                selections.forEach(item => {
                    const key = (item.is_variation && item.parent_id) ? item.parent_id : item.item_id;
                    if (!itemCounts[key]) itemCounts[key] = [];
                    itemCounts[key].push(item);
                });
                $.each(itemCounts, function (prodId, items) {
                    let $productItem = $group.find('.stakko-product-item[data-product-id="' + prodId + '"]');
                    if (!$productItem.length) { const $input = $group.find('input[value="' + prodId + '"]'); if ($input.length) $productItem = $input.closest('.stakko-product-item'); }
                    // Prodotto esaurito dopo l'aggiunta al carrello: non lo ripristiniamo, il gruppo segnala cosa manca
                    if ($productItem.length && !$productItem.hasClass('stakko-out-of-stock')) {
                        const $checkbox = $productItem.find('input[type="checkbox"], input[type="radio"]');
                        if ($checkbox.length) {
                            $checkbox.prop('checked', true).trigger('change');
                            if (items[0].is_variation) waitForAndPopulate($productItem.find('.stakko-variation-container'), items[0].attributes);
                        }
                        // Azione stakko.configurator.editPrefillItem: ripristina il resto delle scelte salvate nel carrello
                        // per questo prodotto (items = righe salvate; waitForAndPopulate imposta le variazioni in un contenitore)
                        doAction('stakko.configurator.editPrefillItem', $productItem, items, { $group: $group, hasChoiceInput: $checkbox.length > 0, waitForAndPopulate: waitForAndPopulate }, configurator);
                    }
                });
            });
            setTimeout(updateBundleState, 1500);
        }
        initEditMode();
        setTimeout(() => updateBundleState(), 500);
    }); // END $bundleForm.each

    initSmartSelect();
    initLightbox();

    // 8. GALLERIA MICRO-CAROUSEL
    $('body').on('click', '.stakko-next', function (e) {
        e.preventDefault(); e.stopPropagation();
        const $wrapper = $(this).closest('.stakko-gallery-wrapper');
        const $current = $wrapper.find('.stakko-thumbnail-image.active');
        let $next = $current.next('img');
        if ($next.length === 0) $next = $wrapper.find('img').first();
        switchImage($wrapper, $current, $next);
    });
    $('body').on('click', '.stakko-prev', function (e) {
        e.preventDefault(); e.stopPropagation();
        const $wrapper = $(this).closest('.stakko-gallery-wrapper');
        const $current = $wrapper.find('.stakko-thumbnail-image.active');
        let $prev = $current.prev('img');
        if ($prev.length === 0) $prev = $wrapper.find('img').last();
        switchImage($wrapper, $current, $prev);
    });
    function switchImage($wrapper, $current, $target) {
        $current.removeClass('active'); $target.addClass('active');
        const total = $wrapper.find('img').length;
        const realIdx = $wrapper.find('img').index($target) + 1;
        $wrapper.find('.stakko-gallery-counter').text(realIdx + '/' + total);
    }

    // 9. LIGHTBOX
    window.openLightbox = function (imageUrl, caption) {
        const $lightbox = $('#stakko-lightbox');
        $lightbox.find('.stakko-lightbox-image').attr('src', imageUrl);
        $lightbox.find('.stakko-lightbox-caption').text(caption);
        $lightbox.css('display', 'flex').hide().fadeIn(300).css('opacity', '1').addClass("show");
        $('body').css('overflow', 'hidden');
    };
    window.closeLightbox = function () {
        const $lightbox = $('#stakko-lightbox');
        $lightbox.fadeOut(300, function () { $(this).css('display', 'none').removeClass("show"); });
        $('body').css('overflow', '');
        setTimeout(() => { $lightbox.find('.stakko-lightbox-image').attr('src', ''); }, 300);
    };
    function initLightbox() {
        $bundleForm.off('click', '.stakko-thumbnail-image');
        $bundleForm.on('click', '.stakko-thumbnail-image', function (e) {
            e.preventDefault(); e.stopPropagation();
            if ($(this).hasClass('active')) {
                const $image = $(this);
                const fullUrl = $image.data('full-image') || $image.attr('src');
                window.openLightbox(fullUrl, $image.closest('.stakko-product-item').find('.stakko-product-name').text());
            }
        });
        $(document).off('click.stakko-lb').on('click.stakko-lb', '.stakko-lightbox-close, .stakko-lightbox', function (e) {
            if (e.target === this || $(e.target).hasClass('stakko-lightbox-close')) window.closeLightbox();
        });
        $(document).off('keyup.stakko-lb').on('keyup.stakko-lb', function (e) { if (e.key === 'Escape') window.closeLightbox(); });
        $(document).off('click.stakko-lb-img').on('click.stakko-lb-img', '.stakko-lightbox-image', function (e) { e.stopPropagation(); });

        // 10. MODALE DESCRIZIONE COMPLETA PRODOTTO
        $bundleForm.off('click.stakko-desc', '.stakko-open-desc-modal').on('click.stakko-desc', '.stakko-open-desc-modal', function (e) {
            e.preventDefault();
            e.stopPropagation();
            const $btn = $(this);
            const $item = $btn.closest('.stakko-product-item');
            const $tpl = $item.find('.stakko-full-description-template');
            if ($tpl.length === 0) return false;
            const title = $tpl.attr('data-product-title') || $item.find('.stakko-product-name').text().trim();
            const html = $tpl.html();
            const modalEl = document.getElementById('stakko-desc-modal');
            if (!modalEl) return false;
            $(modalEl).find('.stakko-desc-modal-title').text(title);
            $(modalEl).find('.stakko-desc-modal-body').html(html);
            if (typeof modalEl.showModal === 'function') {
                if (!modalEl.open) modalEl.showModal();
            } else {
                $(modalEl).attr('open', 'open').addClass('show');
            }
            return false;
        });

        $(document).off('click.stakko-desc-close').on('click.stakko-desc-close', '.stakko-desc-modal-close, #stakko-desc-modal', function (e) {
            const modalEl = document.getElementById('stakko-desc-modal');
            if (!modalEl) return;
            if (e.target === modalEl || $(e.target).closest('.stakko-desc-modal-close').length > 0) {
                if (typeof modalEl.close === 'function' && modalEl.open) {
                    modalEl.close();
                } else {
                    $(modalEl).removeAttr('open').removeClass('show');
                }
            }
        });
    }
}); // END READY

// =========================================================================
// Finestra con la descrizione completa del prodotto (pulsante "Leggi descrizione completa")
// =========================================================================
document.addEventListener("click", function(e) {
    var openBtn = e.target.closest ? e.target.closest(".stakko-open-desc-modal") : null;
    if (openBtn) {
        e.preventDefault();
        e.stopPropagation();
        var item = openBtn.closest(".stakko-product-item");
        if (!item) return;
        var tpl = item.querySelector(".stakko-full-description-template");
        var modal = document.getElementById("stakko-desc-modal");
        if (!tpl || !modal) return;
        var titleEl = modal.querySelector(".stakko-desc-modal-title");
        var bodyEl = modal.querySelector(".stakko-desc-modal-body");
        if (titleEl) titleEl.textContent = tpl.getAttribute("data-product-title") || "";
        if (bodyEl) bodyEl.innerHTML = tpl.innerHTML;
        if (typeof modal.showModal === "function") {
            if (!modal.open) modal.showModal();
        } else {
            modal.setAttribute("open", "open");
        }
        return;
    }
    var modalEl = document.getElementById("stakko-desc-modal");
    if (modalEl && modalEl.open) {
        var closeBtn = e.target.closest ? e.target.closest(".stakko-desc-modal-close") : null;
        if (closeBtn || e.target === modalEl) {
            if (typeof modalEl.close === "function") modalEl.close();
            else modalEl.removeAttribute("open");
        }
    }
}, true);
