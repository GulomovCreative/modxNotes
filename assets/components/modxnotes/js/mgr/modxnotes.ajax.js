modxNotes.Ajax = function(action, data, form, reload = false) {
    if (!action) { return false; };

    modxNotes.loading = true;

    var defaultParams = {
        action: action,
        HTTP_MODAUTH: modxNotes.config.http_modauth,
    };

    var params = Object.assign(defaultParams, data);
    var xhr = new XMLHttpRequest();
    xhr.open('POST', modxNotes.config.connectorUrl);
    xhr.onreadystatechange = function() {
        if (xhr.readyState == 4 && xhr.status == 200) {
            try {
                var data = JSON.parse(xhr.responseText);
                if (data.success) {
                    switch (action) {
                        case 'mgr/item/getlist':
                            modxNotes.elements.grid.classList.add('modxnote-grid--loading');
                            modxNotes.total = data.total;

                            var tmp = [];
                            data.results.forEach(function(element) {
                                var col = modxNotes.Utils.createElement('column');
                                col.append(modxNotes.Utils.createElement('item', element));
                                tmp.push(col);
                            });

                            if (!modxNotes.count || reload) {
                                modxNotes.elements.grid.innerHTML = '';
                                tmp.map(function(el) {
                                    modxNotes.elements.grid.append(el);
                                });

                                if (modxNotes.config.permissions.save) {
                                    var col = modxNotes.Utils.createElement('column', null, false);
                                    col.append(modxNotes.Utils.createElement('add'));
                                    modxNotes.elements.grid.append(col);
                                }
                                modxNotes.count = data.results.length;

                            } else {
                                // Before the "+" column or a new note; without modxnotes_save every column is locked, so to the end
                                var add = modxNotes.config.permissions.save ? modxNotes.elements.grid.querySelector('.modxnote-column--locked') : null;
                                tmp.map(function(el) {
                                    modxNotes.elements.grid.insertBefore(el, add);
                                });

                                modxNotes.count += data.results.length;
                            }

                            modxNotes.elements.grid.classList.remove('modxnote-grid--loading');
                            modxNotes.elements.grid.classList.remove('modxnote-grid--updating');

                            break;
                        case 'mgr/item/changecolor':
                            form.querySelector('[name=color]').value = params.color;
                            var color = params.color || 'white';
                            form.querySelector('.modxnote-color--active').classList.remove('modxnote-color--active');
                            form.querySelector('.modxnote-color.modxnote--' + color).classList.add('modxnote-color--active');
                            form.className = 'modxnote modxnote--' + color;
                            break;
                        case 'mgr/item/enable':
                        case 'mgr/item/disable':
                            var status = action == 'mgr/item/enable' ? 1 : 0;
                            form.querySelector('[name=active]').value = status;
                            if (status == 1) {
                                form.classList.remove('modxnote--disabled');
                            } else {
                                form.classList.add('modxnote--disabled');
                            }
                            break;
                        case 'mgr/item/create':
                            modxNotes.reload({
                                start: 0,
                                limit: ++modxNotes.count,
                            }, true);
                            break;
                        case 'mgr/item/remove':
                            form.parentNode.remove();
                            modxNotes.count--;
                            break;
                        case 'mgr/item/sort':
                            modxNotes.reload({
                                start: 0,
                                limit: modxNotes.count,
                            }, true);
                            break;
                    }
                } else {
                    // A denied permission or a plugin that cancelled the action
                    if (data.message) {
                        MODx.msg.alert(_('error'), data.message);
                    }
                    (form ? data.data || [] : []).forEach(function(el) {
                        var input = form.querySelector('[name=' + el.id + ']');
                        input.setAttribute('title', el.msg);
                        input.parentNode.setAttribute('title', el.msg);
                        input.classList.add('error');
                    });
                }
            } catch(err) {
                console.log(err.message + ' in ' + xhr.responseText);
                return;
            }
            modxNotes.loading = false;
        }
    }
    // URLSearchParams кодирует значения и сам ставит Content-Type application/x-www-form-urlencoded
    xhr.send(new URLSearchParams(params));
}