/*
 * assets/admin-settings.js
 * Pagina "Bundle Settings": colonne della griglia e copia degli shortcode.
 * Copyright (c) 2025 Gianfranco Greco
 * Licensed under the GNU GPL v2 or later: https://www.gnu.org/licenses/gpl-2.0.html
 */

document.addEventListener('DOMContentLoaded', function () {
    var layoutSelect = document.getElementById('stakko_items_layout');
    var colsRow = document.getElementById('stakko_grid_columns_row');
    if (layoutSelect && colsRow) {
        var toggleCols = function () {
            colsRow.style.opacity = layoutSelect.value === 'grid' ? '1' : '0.55';
        };
        layoutSelect.addEventListener('change', toggleCols);
        toggleCols();
    }
});

document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.stakko-shortcode-copy').forEach(function (el) {
        el.addEventListener('click', function () {
            const shortcode = this.dataset.shortcode;
            navigator.clipboard.writeText(shortcode).then(function () {
                // Visual feedback
                el.style.background = '#00a32a';
                el.style.color = '#fff';
                setTimeout(function () {
                    el.style.background = '#f0f0f1';
                    el.style.color = '';
                }, 500);
            });
        });

        // Hover effect
        el.addEventListener('mouseenter', function () {
            if (this.style.background !== 'rgb(0, 163, 42)') {
                this.style.background = '#dcdcde';
            }
        });
        el.addEventListener('mouseleave', function () {
            if (this.style.background !== 'rgb(0, 163, 42)') {
                this.style.background = '#f0f0f1';
            }
        });
    });
});
