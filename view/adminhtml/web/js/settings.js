/**
 * The number and the messages by order status, in Stores > Configuration.
 * What is saved lives in two hidden fields as JSON; everything visible is drawn from them.
 */
define(['jquery', 'mage/translate'], function ($, $t) {
    'use strict';

    const KEY_FIELD = 'bizway_messages_connection_api_key',
        NUMBER_FIELD = 'bizway_messages_connection_number';

    function read(field, fallback) {
        try {
            return JSON.parse(field.value) || fallback;
        } catch (e) {
            return fallback;
        }
    }

    function el(tag, props, children) {
        const node = Object.assign(document.createElement(tag), props || {});

        (children || []).forEach((child) => node.append(child));
        return node;
    }

    function select(options, value, label, onchange) {
        const node = el('select', {className: 'admin__control-select select'});

        node.setAttribute('aria-label', label);
        options.forEach((o) => node.append(el('option', {value: o.value, textContent: o.label, disabled: !!o.disabled})));
        node.value = value;
        node.addEventListener('change', () => onchange(node.value));
        return node;
    }

    return function (config) {
        const numberField = document.getElementById(NUMBER_FIELD),
            numberBox = document.getElementById('bizway-messages-number'),
            keyField = document.getElementById(KEY_FIELD),
            field = document.getElementById(config.field),
            box = document.getElementById('bizway-messages-by-status'),
            saved = read(numberField, null);
        let number = saved,
            numbers = saved ? [Object.assign({connected: true}, saved)] : [],
            numbersError = '',
            templates = null,
            templatesError = '',
            messages = read(field, []);

        /** "Use Default" disables what is in the cell; what we draw later has to follow it. */
        function inherits(target) {
            const inherit = document.getElementById(target.id + '_inherit');

            return !!inherit && inherit.checked;
        }

        function show(target, container, children) {
            container.replaceChildren(...children);
            if (inherits(target)) {
                container.querySelectorAll('select, textarea, button').forEach((node) => {
                    node.disabled = true;
                });
            }
        }

        function ask(params) {
            return $.ajax({
                url: config.url,
                type: 'POST',
                dataType: 'json',
                data: Object.assign({'form_key': window.FORM_KEY, 'api_key': keyField ? keyField.value : ''}, params)
            }).then((answer) => answer, () => $.Deferred().resolve({error: $t('The list could not be loaded. Try again.')}));
        }

        function store() {
            field.value = messages.length ? JSON.stringify(messages) : '';
        }

        function note(text, kind) {
            return el('div', {className: 'message message-' + kind, textContent: text});
        }

        function drawNumber() {
            const options = [{value: '', label: $t('Choose a number')}].concat(numbers.map((n) => ({
                    value: n.id,
                    label: n.label + (n.official ? ' - ' + $t('official') : '') + (n.connected ? '' : ' - ' + $t('not connected'))
                }))),
                children = [
                    select(options, number ? number.id : '', $t('Number'), (id) => {
                        number = numbers.find((n) => n.id === id) || null;
                        numberField.value = number ? JSON.stringify({id: number.id, official: number.official, label: number.label}) : '';
                        drawNumber();
                        loadTemplates();
                    }),
                    el('button', {type: 'button', className: 'action-default', textContent: $t('Load numbers'), onclick: loadNumbers})
                ];

            if (numbersError) {
                children.push(note(numbersError, 'error'));
            }
            if (number && !number.official) {
                children.push(note($t('This number is connected by QR code. WhatsApp can block such numbers when they send automatic messages. An official number does not have this risk.'), 'warning'));
            }
            show(numberField, numberBox, children);
        }

        function templateEditor(message) {
            const key = (t) => t.name + '|' + t.language,
                current = message.template || null,
                known = (templates || []).find((t) => current && key(t) === key(current)),
                options = [{value: '', label: $t('Choose a template')}].concat((templates || []).map((t) => ({value: key(t), label: t.name + ' (' + t.language + ')'}))),
                children = [];

            if (current && !known) {
                options.push({value: key(current), label: current.name + ' (' + current.language + ')'});
            }
            children.push(select(options, current ? key(current) : '', $t('Template'), (value) => {
                const t = (templates || []).find((item) => key(item) === value);

                if (t) {
                    message.template = {
                        name: t.name,
                        language: t.language,
                        values: Array.from({length: t.variables}, (_, i) => ['first_name', 'order'][i] || 'status')
                    };
                } else {
                    delete message.template;
                }
                store();
                drawMessages();
            }));
            if (current && !known && templates) {
                children.push(note($t('This template is no longer approved or was deleted. Choose another one.'), 'error'));
            }
            if (known) {
                children.push(el('p', {className: 'bizway-messages-preview', textContent: known.body}));
            }
            (current ? current.values : []).forEach((value, i) => {
                const label = '{{' + (i + 1) + '}}';

                children.push(el('label', {className: 'bizway-messages-value'}, [
                    el('span', {textContent: label}),
                    select(config.values, value, label, (chosen) => {
                        current.values[i] = chosen;
                        store();
                    })
                ]));
            });
            return children;
        }

        function textEditor(message) {
            const area = el('textarea', {className: 'admin__control-textarea', rows: 4, maxLength: 4096, value: message.text || ''}),
                keep = () => {
                    message.text = area.value;
                    store();
                };

            area.setAttribute('aria-label', $t('Text'));
            area.addEventListener('input', keep);
            return [area, el('div', {className: 'bizway-messages-insert'}, config.values.map((v) => el('button', {
                type: 'button',
                className: 'action-default',
                textContent: v.label,
                title: '{' + v.value + '}',
                onclick: () => {
                    area.setRangeText('{' + v.value + '}', area.selectionStart, area.selectionEnd, 'end');
                    area.focus();
                    keep();
                }
            })))];
        }

        function drawMessages() {
            const children = [];

            if (!number) {
                show(field, box, [el('p', {textContent: $t('Choose a number first.')})]);
                return;
            }
            if (templatesError) {
                children.push(note(templatesError, 'error'));
            }
            if (number.official && templates && !templates.length) {
                children.push(note($t('This number has no approved template. Create one in Bizway Mensagens, under Templates.'), 'warning'));
            }
            messages.forEach((message, index) => {
                const statuses = config.statuses.map((s) => Object.assign({}, s, {
                    disabled: s.value !== message.status && messages.some((m) => m.status === s.value)
                }));

                if (!config.statuses.some((s) => s.value === message.status)) {
                    statuses.unshift({value: message.status, label: message.status || $t('Choose an order status')});
                }
                children.push(el('div', {className: 'bizway-messages-row'}, [
                    el('div', {className: 'bizway-messages-status'}, [
                        select(statuses, message.status, $t('Order status'), (status) => {
                            message.status = status;
                            store();
                            drawMessages();
                        }),
                        el('button', {
                            type: 'button',
                            className: 'action-default',
                            textContent: $t('Remove'),
                            onclick: () => {
                                messages.splice(index, 1);
                                store();
                                drawMessages();
                            }
                        })
                    ]),
                    el('div', {className: 'bizway-messages-content'}, number.official ? templateEditor(message) : textEditor(message))
                ]));
            });
            children.push(el('button', {
                type: 'button',
                className: 'action-default',
                textContent: $t('Add a message'),
                onclick: () => {
                    messages.push(Object.assign({status: ''}, number.official ? {} : {
                        text: $t('Hi {first_name}! Your order {order} at {store} is now: {status}.')
                    }));
                    store();
                    drawMessages();
                }
            }));
            show(field, box, children);
        }

        function loadTemplates() {
            const asked = number;

            templates = null;
            templatesError = '';
            drawMessages();
            if (!asked || !asked.official) {
                return;
            }
            ask({number: asked.id}).then((answer) => {
                if (number !== asked) {
                    return;
                }
                templates = answer.templates || null;
                templatesError = answer.error || '';
                drawMessages();
            });
        }

        function loadNumbers() {
            ask({}).then((answer) => {
                numbersError = answer.error || '';
                if (answer.numbers) {
                    numbers = answer.numbers;
                    if (number) {
                        const listed = numbers.find((n) => n.id === number.id);

                        if (listed) {
                            number = listed;
                        } else {
                            numbers = numbers.concat(Object.assign({}, number, {connected: false}));
                        }
                    }
                }
                drawNumber();
                loadTemplates();
            });
        }

        drawNumber();
        drawMessages();
        if (keyField && keyField.value || saved) {
            loadNumbers();
        }
    };
});
