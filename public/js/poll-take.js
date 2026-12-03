// Кнопка «Завершить опрос» недоступна, пока не отвечены обязательные вопросы.
// Это только удобство: сервер проверяет ответы независимо от JavaScript.
(function () {
    var form = document.getElementById('take-form');
    if (!form) return;
    var button = document.getElementById('finish-btn');

    function isAnswered(fs) {
        var type = fs.dataset.type;
        if (type === 'text') {
            var ta = fs.querySelector('textarea');
            return ta.value.trim().length > 0;
        }
        var checked = fs.querySelectorAll('input:checked').length;
        if (type === 'multiple') {
            return checked >= parseInt(fs.dataset.min, 10) && checked <= parseInt(fs.dataset.max, 10);
        }
        return checked === 1;
    }

    function update() {
        var ok = true;
        form.querySelectorAll('fieldset.question').forEach(function (fs) {
            var type = fs.dataset.type;
            if (fs.dataset.required === '1' && !isAnswered(fs)) ok = false;
            // для multiple — не больше max даже у необязательного
            if (type === 'multiple') {
                var c = fs.querySelectorAll('input:checked').length;
                if (c > parseInt(fs.dataset.max, 10)) ok = false;
                if (fs.dataset.required !== '1' && c > 0 && c < parseInt(fs.dataset.min, 10)) ok = false;
            }
        });
        button.disabled = !ok;
    }

    form.addEventListener('input', update);
    form.addEventListener('change', update);
    form.addEventListener('submit', function () {
        // защита от двойного клика (на сервере дополнительно одноразовый токен)
        setTimeout(function () { button.disabled = true; }, 0);
    });
    update();
})();
