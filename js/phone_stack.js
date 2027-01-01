/* Lists marked table.phone-stack stack each row on a phone (css in itflow_custom.css). Each cell gets its column's heading as a label, so
   the list pages only need the class. */
(function () {
    document.querySelectorAll('table.phone-stack').forEach(function (table) {
        if (!table.tHead || !table.tHead.rows.length) { return; }
        var heads = Array.prototype.map.call(table.tHead.rows[0].cells, function (cell) { return cell.textContent.replace(/\s+/g, ' ').trim(); });
        Array.prototype.forEach.call(table.tBodies, function (body) {
            Array.prototype.forEach.call(body.rows, function (row) {
                if (row.cells.length !== heads.length) { return; }   // "no results" and group rows stay as they are
                var titled = false;
                Array.prototype.forEach.call(row.cells, function (cell, i) {
                    var text = cell.textContent.trim();
                    if (i === 0 && cell.querySelector('input[type="checkbox"]')) { cell.classList.add('ps-check'); return; }
                    if (i === row.cells.length - 1 && /^(actions?)?$/i.test(heads[i]) && cell.querySelector('a, button')) { cell.classList.add('ps-act'); return; }
                    if ((text === '' || text === '-') && !cell.querySelector('a, button, img, input, i, svg, canvas, .badge, .progress')) { cell.classList.add('ps-empty'); return; }
                    if (!titled) { cell.classList.add('ps-title'); titled = true; return; }
                    cell.setAttribute('data-label', heads[i]);
                });
            });
        });
    });
})();
