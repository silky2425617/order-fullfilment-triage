(function () {
    var selectAll = document.getElementById('select-all');
    var bulkButton = document.getElementById('bulk-dispatch');
    var selectionCount = document.getElementById('selection-count');
    var checkboxes = Array.prototype.slice.call(document.querySelectorAll('.order-checkbox'));

    function updateSelection() {
        var selected = checkboxes.filter(function (checkbox) {
            return checkbox.checked;
        }).length;

        bulkButton.disabled = selected === 0;
        selectionCount.textContent = selected + ' selected';

        if (selectAll) {
            selectAll.checked = checkboxes.length > 0 && selected === checkboxes.length;
            selectAll.indeterminate = selected > 0 && selected < checkboxes.length;
        }
    }

    if (selectAll) {
        selectAll.addEventListener('change', function () {
            checkboxes.forEach(function (checkbox) {
                checkbox.checked = selectAll.checked;
            });
            updateSelection();
        });
    }

    checkboxes.forEach(function (checkbox) {
        checkbox.addEventListener('change', updateSelection);
    });

    document.addEventListener('keydown', function (event) {
        if (event.key !== '/' || event.ctrlKey || event.metaKey || event.altKey) {
            return;
        }

        var target = event.target;
        if (target && (target.tagName === 'INPUT' || target.tagName === 'TEXTAREA' || target.isContentEditable)) {
            return;
        }

        var search = document.querySelector('input[name="search"]');
        if (search) {
            event.preventDefault();
            search.focus();
        }
    });

    updateSelection();
}());
