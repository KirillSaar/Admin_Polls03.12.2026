// Конструктор вопросов на странице создания/редактирования опроса.
// Вопросы и варианты добавляются без перезагрузки страницы. Все тексты выводятся через
// textContent / value (никакого innerHTML с пользовательскими данными — защита от XSS).
(function () {
    var dataEl = document.getElementById('poll-form-data');
    var root = document.getElementById('questions-root');
    if (!dataEl || !root) return;

    var data = JSON.parse(dataEl.textContent);
    var mode = data.mode;                 // full | locked | answered
    var types = data.types;
    var errors = data.errors || {};
    var showErrors = true;                // ошибки сервера показываем до первого изменения структуры
    var canChangeStructure = mode === 'full';
    var canReorder = mode !== 'answered';

    var state = (data.questions || []).map(normalize);
    if (state.length === 0 && canChangeStructure) state.push(newQuestion());

    function normalize(q) {
        return {
            id: q.id || '',
            type: q.type || 'single',
            text: q.text || '',
            is_required: !(q.is_required === false || q.is_required === '0' || q.is_required === 0),
            min_choices: q.min_choices == null ? '' : String(q.min_choices),
            max_choices: q.max_choices == null ? '' : String(q.max_choices),
            scale_max: q.scale_max == null ? '' : String(q.scale_max),
            options: (q.options || []).map(function (o) { return { id: o.id || '', text: o.text || '' }; })
        };
    }

    function newQuestion() {
        return { id: '', type: 'single', text: '', is_required: true, min_choices: '1', max_choices: '2', scale_max: '5',
            options: [{ id: '', text: '' }, { id: '', text: '' }] };
    }

    function el(tag, attrs, children) {
        var node = document.createElement(tag);
        Object.keys(attrs || {}).forEach(function (k) {
            if (k === 'text') node.textContent = attrs[k];
            else if (k === 'value') node.value = attrs[k];
            else if (k === 'checked' || k === 'disabled') node[k] = !!attrs[k];
            else if (k.indexOf('on') === 0) node.addEventListener(k.substring(2), attrs[k]);
            else node.setAttribute(k, attrs[k]);
        });
        (children || []).forEach(function (c) { if (c) node.appendChild(c); });
        return node;
    }

    function errorFor(path) {
        if (!showErrors || !errors[path]) return null;
        return el('div', { 'class': 'field-error', text: errors[path][0] });
    }

    function add(parent, child) {
        if (child) parent.appendChild(child);
    }

    function hidden(name, value) {
        return el('input', { type: 'hidden', name: name, value: value });
    }

    function structureChanged() {
        showErrors = false;
        render();
    }

    function renderQuestion(q, i) {
        var base = 'questions[' + i + ']';
        var path = 'questions.' + i;
        var box = el('div', { 'class': 'card question-edit' });

        // Заголовок карточки: номер + кнопки порядка/удаления
        var tools = el('div', { 'class': 'q-tools' }, [el('strong', { text: 'Вопрос ' + (i + 1) })]);
        if (canReorder) {
            tools.appendChild(el('button', { type: 'button', 'class': 'btn btn-small', text: '↑', disabled: i === 0,
                onclick: function () { move(i, -1); } }));
            tools.appendChild(el('button', { type: 'button', 'class': 'btn btn-small', text: '↓', disabled: i === state.length - 1,
                onclick: function () { move(i, 1); } }));
        }
        if (canChangeStructure) {
            tools.appendChild(el('button', { type: 'button', 'class': 'btn btn-small btn-danger', text: 'Удалить вопрос',
                disabled: state.length === 1,
                onclick: function () { state.splice(i, 1); structureChanged(); } }));
        }
        box.appendChild(tools);
        add(box, errorFor(path));
        if (q.id) box.appendChild(hidden(base + '[id]', q.id));

        // Тип
        var typeSelect = el('select', { name: base + '[type]', disabled: !canChangeStructure,
            onchange: function (e) {
                q.type = e.target.value;
                if ((q.type === 'single' || q.type === 'multiple') && q.options.length < 2) {
                    q.options = [{ id: '', text: '' }, { id: '', text: '' }];
                }
                structureChanged();
            } });
        Object.keys(types).forEach(function (code) {
            var opt = el('option', { value: code, text: types[code] });
            if (code === q.type) opt.selected = true;
            typeSelect.appendChild(opt);
        });
        box.appendChild(el('label', {}, [document.createTextNode('Тип *'), typeSelect]));
        if (!canChangeStructure) box.appendChild(hidden(base + '[type]', q.type));
        add(box, errorFor(path + '.type'));

        // Текст вопроса
        box.appendChild(el('label', {}, [document.createTextNode('Вопрос *'),
            el('input', { type: 'text', name: base + '[text]', value: q.text, maxlength: '255', required: 'required',
                oninput: function (e) { q.text = e.target.value; } })]));
        add(box, errorFor(path + '.text'));

        // Обязательность: hidden 0 + checkbox 1
        var reqChange = mode === 'full';
        var req = el('label', { 'class': 'inline' }, [
            reqChange ? hidden(base + '[is_required]', '0') : null,
            el('input', { type: 'checkbox', name: reqChange ? base + '[is_required]' : '', value: '1', checked: q.is_required,
                disabled: !reqChange, onchange: function (e) { q.is_required = e.target.checked; } }),
            document.createTextNode(' Обязательный вопрос')
        ]);
        box.appendChild(req);
        if (!reqChange) box.appendChild(hidden(base + '[is_required]', q.is_required ? '1' : '0'));
        add(box, errorFor(path + '.is_required'));

        // Параметры типа
        if (q.type === 'multiple') {
            box.appendChild(el('div', { 'class': 'row' }, [
                numberField('min', base + '[min_choices]', q, 'min_choices'),
                numberField('max', base + '[max_choices]', q, 'max_choices')
            ]));
            add(box, errorFor(path + '.min_choices'));
            add(box, errorFor(path + '.max_choices'));
        }
        if (q.type === 'scale') {
            var scale = el('select', { name: base + '[scale_max]', disabled: !canChangeStructure,
                onchange: function (e) { q.scale_max = e.target.value; } });
            ['5', '10'].forEach(function (n) {
                var o = el('option', { value: n, text: '1 – ' + n });
                if (String(q.scale_max) === n) o.selected = true;
                scale.appendChild(o);
            });
            if (!q.scale_max) q.scale_max = '5';
            box.appendChild(el('label', {}, [document.createTextNode('Шкала (N) *'), scale]));
            if (!canChangeStructure) box.appendChild(hidden(base + '[scale_max]', q.scale_max));
            add(box, errorFor(path + '.scale_max'));
        }

        // Варианты ответа
        if (q.type === 'single' || q.type === 'multiple') {
            var list = el('div', { 'class': 'options' }, [el('div', { 'class': 'muted small', text: 'Варианты ответа (от 2 до 6, до 128 символов)' })]);
            q.options.forEach(function (o, j) {
                var obase = base + '[options][' + j + ']';
                var row = el('div', { 'class': 'option-row' }, [
                    o.id ? hidden(obase + '[id]', o.id) : null,
                    el('input', { type: 'text', name: obase + '[text]', value: o.text, maxlength: '128', required: 'required',
                        oninput: function (e) { o.text = e.target.value; } }),
                    canChangeStructure ? el('button', { type: 'button', 'class': 'btn btn-small btn-danger', text: '×',
                        disabled: q.options.length <= 2,
                        onclick: function () { q.options.splice(j, 1); structureChanged(); } }) : null
                ]);
                list.appendChild(row);
                add(list, errorFor(path + '.options.' + j + '.text'));
            });
            if (canChangeStructure) {
                list.appendChild(el('button', { type: 'button', 'class': 'btn btn-small', text: '+ Вариант',
                    disabled: q.options.length >= 6,
                    onclick: function () { q.options.push({ id: '', text: '' }); structureChanged(); } }));
            }
            box.appendChild(list);
            add(box, errorFor(path + '.options'));
        }

        return box;
    }

    function numberField(label, name, q, key) {
        var input = el('input', { type: 'number', min: '1', max: '6', name: name, value: q[key], disabled: !canChangeStructure,
            oninput: function (e) { q[key] = e.target.value; } });
        var children = [document.createTextNode(label + ' *'), input];
        var wrap = el('label', {}, children);
        if (!canChangeStructure) wrap.appendChild(hidden(name, q[key]));
        return wrap;
    }

    function move(i, delta) {
        var j = i + delta;
        if (j < 0 || j >= state.length) return;
        var tmp = state[i]; state[i] = state[j]; state[j] = tmp;
        structureChanged();
    }

    function render() {
        root.textContent = '';
        state.forEach(function (q, i) { root.appendChild(renderQuestion(q, i)); });
        if (canChangeStructure) {
            root.appendChild(el('button', { type: 'button', 'class': 'btn', text: '+ Добавить вопрос',
                onclick: function () { state.push(newQuestion()); structureChanged(); } }));
        }
    }

    render();
})();
