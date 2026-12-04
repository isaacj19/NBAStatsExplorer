// Small progressive enhancements. Every feature also works without JavaScript.

document.addEventListener('DOMContentLoaded', function () {
    // Searchable player picker: filter the list and show what is selected.
    document.querySelectorAll('.picker').forEach(function (picker) {
        var search = picker.querySelector('.picker-search');
        var items = picker.querySelectorAll('.picker-item');
        var summary = picker.querySelector('.picker-selected');

        function updateSummary() {
            var names = [];
            items.forEach(function (item) {
                if (item.querySelector('input').checked) {
                    names.push(item.textContent.trim());
                }
            });
            summary.textContent = names.length ? 'Selected (' + names.length + '): ' + names.join('; ') : 'None selected yet.';
        }

        search.addEventListener('input', function () {
            var q = search.value.toLowerCase();
            items.forEach(function (item) {
                var match = item.textContent.toLowerCase().indexOf(q) !== -1;
                var checked = item.querySelector('input').checked;
                item.style.display = match || checked ? '' : 'none';
            });
        });
        picker.addEventListener('change', updateSummary);
        updateSummary();
    });

    // Note form: show the player picker or the team select depending on the target type.
    document.querySelectorAll('[data-target-toggle]').forEach(function (radio) {
        function apply() {
            var checked = document.querySelector('[data-target-toggle]:checked');
            if (!checked) return;
            document.querySelectorAll('[data-target-panel]').forEach(function (panel) {
                panel.style.display = panel.getAttribute('data-target-panel') === checked.value ? '' : 'none';
            });
        }
        radio.addEventListener('change', apply);
        apply();
    });

    // Report form: the scope value list matches the chosen scope type.
    document.querySelectorAll('[data-scope-toggle]').forEach(function (select) {
        function apply() {
            document.querySelectorAll('[data-scope-panel]').forEach(function (panel) {
                panel.style.display = panel.getAttribute('data-scope-panel') === select.value ? '' : 'none';
            });
        }
        select.addEventListener('change', apply);
        apply();
    });

    // Starting Five Challenge: live running totals while picking five players.
    var game = document.getElementById('game-board');
    if (game) {
        var boxes = game.querySelectorAll('input[name="players[]"]');
        var submit = game.querySelector('button[type="submit"]');
        var counter = document.getElementById('pick-count');
        function recalc() {
            var totals = { ppg: 0, rpg: 0, apg: 0 };
            var count = 0;
            boxes.forEach(function (box) {
                var row = box.closest('tr');
                if (box.checked) {
                    count++;
                    ['ppg', 'rpg', 'apg'].forEach(function (k) { totals[k] += parseFloat(box.dataset[k] || 0); });
                    row.classList.add('picked');
                } else {
                    row.classList.remove('picked');
                }
            });
            boxes.forEach(function (box) { box.disabled = !box.checked && count >= 5; });
            ['ppg', 'rpg', 'apg'].forEach(function (k) {
                var cell = document.getElementById('total-' + k);
                var target = parseFloat(cell.dataset.target);
                cell.textContent = totals[k].toFixed(1);
                cell.className = totals[k] >= target ? 'hit' : 'miss';
            });
            counter.textContent = count + ' of 5 picked';
            submit.disabled = count !== 5;
        }
        game.addEventListener('change', recalc);
        recalc();
    }
});
