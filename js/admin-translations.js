(function () {
    'use strict';

    if (typeof inlineampTranslations === 'undefined') {
        return;
    }

    var processing = false;
    var timer = null;
    var activePostId = 0;
    var rowHideTimer = null;
    var statusTimer = null;
    var statusPolling = false;
    var blockedRetry = null;
    var manualTarget = null;

    function request(action, values) {
        var body = new URLSearchParams();
        body.set('action', action);
        body.set('nonce', inlineampTranslations.nonce);
        Object.keys(values || {}).forEach(function (key) {
            var value = values[key];
            if (Array.isArray(value)) {
                value.forEach(function (item) {
                    body.append(key + '[]', item);
                });
            } else if (value !== null && typeof value !== 'undefined') {
                body.set(key, value);
            }
        });
        return fetch(inlineampTranslations.ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            body: body
        }).then(function (response) {
            return response.json();
        }).then(function (result) {
            if (!result.success) {
                var error = result.data && result.data.message ? result.data.message : '操作失败。';
                throw new Error(error);
            }
            return result.data;
        });
    }

    function syncLanguageFields() {
        var defaultLanguage = document.getElementById('inlineamp-default-language');
        var enabled = {};
        document.querySelectorAll('input[name="enabled_languages[]"]:checked').forEach(function (input) {
            enabled[input.value] = true;
        });
        document.querySelectorAll('[data-inlineamp-language-fields]').forEach(function (field) {
            var language = field.getAttribute('data-inlineamp-language-fields');
            field.hidden = !enabled[language] || (defaultLanguage && language === defaultLanguage.value);
        });
    }

    document.querySelectorAll('input[name="enabled_languages[]"], #inlineamp-default-language').forEach(function (input) {
        input.addEventListener('change', syncLanguageFields);
    });
    syncLanguageFields();

    document.querySelectorAll('.inlineamp-auto-translate-fixed').forEach(function (button) {
        button.addEventListener('click', function () {
            var languages = inlineampTranslations.fixedTextLanguages || [];
            var notice = document.querySelector('.inlineamp-fixed-translation-notice');
            if (!languages.length) {
                if (notice) {
                    notice.textContent = '请先启用至少一种目标语言并保存设置。';
                }
                return;
            }
            button.disabled = true;
            if (notice) {
                notice.textContent = '正在自动翻译站点固定文本…';
            }
            var sequence = Promise.resolve();
            var translated = 0;
            languages.forEach(function (language) {
                sequence = sequence.then(function () {
                    var textarea = document.getElementById('inlineamp-string-translations-' + language);
                    return request('inlineamp_translate_site_strings', {
                        language: language,
                        translations: textarea ? textarea.value : ''
                    }).then(function (data) {
                        if (textarea) {
                            textarea.value = data.text;
                        }
                        translated += Number(data.translated) || 0;
                    });
                });
            });
            sequence.then(function () {
                button.disabled = false;
                if (notice) {
                    notice.textContent = translated
                        ? '已自动翻译 ' + translated + ' 条固定文本，并写入对应语言输入框。'
                        : '当前没有需要自动翻译的固定文本。';
                }
            }).catch(function (error) {
                button.disabled = false;
                if (notice) {
                    notice.textContent = error.message;
                }
            });
        });
    });

    function render(data) {
        var queue = data.queue;
        var statusText = document.getElementById('inlineamp-progress-text');
        var progress = document.querySelector('.inlineamp-progress');
        var bar = document.querySelector('.inlineamp-progress-bar');
        var cancel = document.querySelector('.inlineamp-cancel-translation');
        var completed = Number(queue.completed) + Number(queue.failed);
        var active = ['running', 'cancelling'].indexOf(queue.status) !== -1;
        var percent = active && queue.total
            ? Math.min(99, Math.round((completed / queue.total) * 100))
            : 0;

        if (statusText) {
            statusText.textContent = queue.message || '暂无翻译任务。';
        }
        if (progress) {
            progress.setAttribute('aria-valuenow', String(percent));
        }
        if (bar) {
            bar.style.width = percent + '%';
        }
        if (cancel) {
            cancel.disabled = ['running', 'cancelling'].indexOf(queue.status) === -1;
        }
        renderStats(data.stats);
        renderRow(data.queue, data.post_statuses);
        renderBlockedRetry(data.queue);
    }

    function renderBlockedRetry(queue) {
        if (!blockedRetry || ['completed', 'completed_with_errors'].indexOf(queue.status) === -1) {
            return;
        }
        var row = document.querySelector(
            '.inlineamp-blocked-row[data-post-id="' + blockedRetry.postId + '"]' +
            '[data-language="' + blockedRetry.language + '"]'
        );
        var button = row && row.querySelector('.inlineamp-retry-blocked');
        var notice = row && row.querySelector('.inlineamp-row-notice');
        if (!row) {
            blockedRetry = null;
            return;
        }
        if (queue.failed > 0) {
            if (button) {
                button.disabled = false;
            }
            if (notice) {
                notice.textContent = '重试后仍失败，已继续保留在“无法翻译”列表。';
                notice.classList.add('is-error');
            }
        } else {
            row.remove();
        }
        blockedRetry = null;
    }

    function renderStats(stats) {
        if (!stats) {
            return;
        }
        Object.keys(stats).forEach(function (language) {
            var card = document.querySelector('.inlineamp-stat[data-language="' + language + '"]');
            if (!card) {
                return;
            }
            var total = card.querySelector('strong');
            if (total) {
                total.textContent = stats[language].translated + '/' + stats[language].total;
            }
        });
    }

    function renderRow(queue, statuses) {
        if (!activePostId) {
            return;
        }
        var row = document.querySelector('[data-translation-row="' + activePostId + '"]') ||
            document.querySelector('[data-translation-panel="' + activePostId + '"]');
        if (!row) {
            return;
        }
        var progress = row.querySelector('.inlineamp-row-progress');
        var track = row.querySelector('.inlineamp-row-progress-track');
        var bar = row.querySelector('.inlineamp-row-progress-bar');
        var text = row.querySelector('.inlineamp-row-progress-text');
        var cancel = row.querySelector('.inlineamp-row-cancel');
        var notice = row.querySelector('.inlineamp-row-notice');
        var completed = Number(queue.completed) + Number(queue.failed);
        var percent = queue.total
            ? Math.min(99, Math.round((completed / queue.total) * 100))
            : 0;
        var finished = ['completed', 'completed_with_errors', 'cancelled', 'idle'].indexOf(queue.status) !== -1;
        window.clearTimeout(rowHideTimer);

        progress.hidden = false;
        if (notice) {
            notice.textContent = '';
            notice.classList.remove('is-error');
        }
        progress.classList.toggle('is-error', queue.status === 'completed_with_errors' || queue.failed > 0);
        track.setAttribute('aria-valuenow', String(percent));
        bar.style.width = (finished ? 100 : percent) + '%';
        text.textContent = queue.status === 'completed'
            ? '翻译完成。'
            : (queue.message || (queue.status === 'running' ? '正在翻译…' : '翻译任务已结束。'));
        cancel.hidden = finished;
        if (statuses) {
            Object.keys(statuses).forEach(function (language) {
                var status = row.querySelector('[data-post-language="' + activePostId + '-' + language + '"]');
                if (!status) {
                    return;
                }
                status.className = 'inlineamp-status-' + statuses[language];
                status.textContent = {
                    translated: '已翻译',
                    stale: '原文已更新',
                    failed: '无法翻译',
                    missing: '未翻译'
                }[statuses[language]] || statuses[language];
            });
        }
        if (queue.status === 'completed' || queue.status === 'cancelled') {
            rowHideTimer = window.setTimeout(function () {
                progress.hidden = true;
                bar.style.width = '0%';
                track.setAttribute('aria-valuenow', '0');
            }, 1800);
        }
    }

    function stop() {
        processing = false;
        window.clearTimeout(timer);
        window.clearTimeout(statusTimer);
        statusPolling = false;
    }

    function pollStatus() {
        if (statusPolling) {
            return;
        }
        statusPolling = true;
        request('inlineamp_translation_status', activePostId ? {post_id: activePostId, compact: 1} : {compact: 1}).then(function (data) {
            statusPolling = false;
            render(data);
            if (data.queue.status === 'running') {
                statusTimer = window.setTimeout(pollStatus, 500);
            }
        }).catch(function () {
            statusPolling = false;
            if (processing) {
                statusTimer = window.setTimeout(pollStatus, 1000);
            }
        });
    }

    function processNext() {
        if (processing) {
            return;
        }
        processing = true;
        request('inlineamp_process_translation', activePostId ? {post_id: activePostId} : {}).then(function (data) {
            processing = false;
            render(data);
            if (data.queue.status === 'running') {
                pollStatus();
            }
        }).catch(function (error) {
            stop();
            var statusText = document.getElementById('inlineamp-progress-text');
            if (statusText) {
                statusText.textContent = error.message;
            }
        });
    }

    function start(postId) {
        activePostId = Number(postId) || 0;
        request('inlineamp_start_translation', postId ? {post_id: postId} : {}).then(function (data) {
            if (activePostId) {
                data.queue.message = '正在连接 DeepSeek 并翻译该内容…';
            }
            render(data);
            processNext();
            pollStatus();
        }).catch(function (error) {
            renderRow({
                completed: 0,
                failed: 1,
                total: 1,
                status: 'completed_with_errors',
                message: error.message
            });
        });
    }

    document.querySelectorAll('.inlineamp-reset-post').forEach(function (button) {
        button.addEventListener('click', function () {
            var postId = Number(button.getAttribute('data-post-id'));
            if (!window.confirm('确定重置这项内容的全部翻译吗？')) {
                return;
            }
            button.disabled = true;
            request('inlineamp_reset_post_translations', {post_id: postId}).then(function (data) {
                button.disabled = false;
                var row = document.querySelector('[data-translation-row="' + postId + '"]');
                var notice = row && row.querySelector('.inlineamp-row-notice');
                if (notice) {
                    notice.textContent = data.message;
                    notice.classList.remove('is-error');
                }
                Object.keys(data.post_statuses || {}).forEach(function (language) {
                    var status = row && row.querySelector('[data-post-language="' + postId + '-' + language + '"]');
                    if (!status) {
                        return;
                    }
                    status.className = 'inlineamp-status-missing';
                    status.textContent = '未翻译';
                });
                if (data.stats) {
                    renderStats(data.stats);
                }
            }).catch(function (error) {
                button.disabled = false;
                var row = document.querySelector('[data-translation-row="' + postId + '"]');
                var notice = row && row.querySelector('.inlineamp-row-notice');
                if (notice) {
                    notice.textContent = error.message;
                    notice.classList.add('is-error');
                }
            });
        });

    });

    document.querySelectorAll('.inlineamp-retry-blocked').forEach(function (button) {
        button.addEventListener('click', function () {
            var postId = Number(button.getAttribute('data-post-id'));
            var language = button.getAttribute('data-language');
            var row = button.closest('.inlineamp-blocked-row');
            var notice = row && row.querySelector('.inlineamp-row-notice');
            button.disabled = true;
            blockedRetry = {postId: postId, language: language};
            request('inlineamp_retry_blocked_translation', {
                post_id: postId,
                language: language
            }).then(function (data) {
                if (notice) {
                    notice.textContent = data.message;
                    notice.classList.remove('is-error');
                }
                activePostId = postId;
                render(data);
                processNext();
                pollStatus();
            }).catch(function (error) {
                blockedRetry = null;
                button.disabled = false;
                if (notice) {
                    notice.textContent = error.message;
                    notice.classList.add('is-error');
                }
            });
        });
    });

    var manualDialog = document.getElementById('inlineamp-manual-dialog');
    var manualForm = manualDialog && manualDialog.querySelector('.inlineamp-manual-form');
    var manualNotice = manualDialog && manualDialog.querySelector('.inlineamp-manual-notice');

    function fillManualField(name, value) {
        var field = document.getElementById('inlineamp-manual-' + name);
        if (field) {
            field.value = Array.isArray(value) ? value.join('\n') : (value || '');
        }
    }

    function splitManualLines(value) {
        if (!value.trim()) {
            return [];
        }
        return value.split(/\r\n|\r|\n/);
    }

    document.querySelectorAll('.inlineamp-manual-translation').forEach(function (button) {
        button.addEventListener('click', function () {
            if (!manualDialog) {
                return;
            }
            var row = button.closest('.inlineamp-blocked-row');
            manualTarget = {
                postId: Number(button.getAttribute('data-post-id')),
                language: button.getAttribute('data-language'),
                row: row,
                button: button
            };
            button.disabled = true;
            if (manualNotice) {
                manualNotice.textContent = '正在读取原文和现有译文…';
            }
            request('inlineamp_get_manual_translation', {
                post_id: manualTarget.postId,
                language: manualTarget.language
            }).then(function (data) {
                Object.keys(data.source || {}).forEach(function (name) {
                    var source = manualDialog.querySelector('[data-manual-source="' + name + '"]');
                    if (source) {
                        source.textContent = Array.isArray(data.source[name])
                            ? data.source[name].join('\n')
                            : (data.source[name] || '');
                    }
                });
                Object.keys(data.translation || {}).forEach(function (name) {
                    fillManualField(name, data.translation[name]);
                });
                var language = manualDialog.querySelector('#inlineamp-manual-language');
                if (language) {
                    language.textContent = '目标语言：' + manualTarget.language.toUpperCase()
                        + '。分类和标签必须保持原文顺序和数量。';
                }
                if (manualNotice) {
                    manualNotice.textContent = '';
                }
                button.disabled = false;
                if (typeof manualDialog.showModal === 'function') {
                    manualDialog.showModal();
                } else {
                    window.alert('当前浏览器不支持翻译编辑窗口，请升级浏览器后重试。');
                }
            }).catch(function (error) {
                button.disabled = false;
                manualTarget = null;
                var notice = row && row.querySelector('.inlineamp-row-notice');
                if (notice) {
                    notice.textContent = error.message;
                    notice.classList.add('is-error');
                }
            });
        });
    });

    if (manualDialog) {
        manualDialog.querySelectorAll('.inlineamp-manual-close').forEach(function (button) {
            button.addEventListener('click', function () {
                manualDialog.close();
                manualTarget = null;
            });
        });
        manualDialog.addEventListener('cancel', function () {
            manualTarget = null;
        });
    }

    if (manualForm) {
        manualForm.addEventListener('submit', function (event) {
            event.preventDefault();
            if (!manualTarget) {
                return;
            }
            var saveButton = manualForm.querySelector('.inlineamp-manual-save');
            saveButton.disabled = true;
            if (manualNotice) {
                manualNotice.textContent = '正在保存…';
            }
            var categories = splitManualLines(document.getElementById('inlineamp-manual-categories').value);
            var tags = splitManualLines(document.getElementById('inlineamp-manual-tags').value);
            request('inlineamp_save_manual_translation', {
                post_id: manualTarget.postId,
                language: manualTarget.language,
                title: document.getElementById('inlineamp-manual-title').value,
                excerpt: document.getElementById('inlineamp-manual-excerpt').value,
                content: document.getElementById('inlineamp-manual-content').value,
                categories: categories,
                categories_empty: categories.length ? 0 : 1,
                tags: tags,
                tags_empty: tags.length ? 0 : 1
            }).then(function (data) {
                saveButton.disabled = false;
                renderStats(data.stats);
                var status = document.querySelector(
                    '[data-post-language="' + manualTarget.postId + '-' + manualTarget.language + '"]'
                );
                if (status) {
                    status.className = 'inlineamp-status-translated';
                    status.textContent = '已翻译';
                }
                if (manualTarget.row) {
                    manualTarget.row.remove();
                }
                manualDialog.close();
                manualTarget = null;
            }).catch(function (error) {
                saveButton.disabled = false;
                if (manualNotice) {
                    manualNotice.textContent = error.message;
                }
            });
        });
    }

    function cancelActive(button) {
        button.disabled = true;
        var statusText = document.getElementById('inlineamp-progress-text');
        if (statusText) {
            statusText.textContent = '翻译已中止，正在确认当前请求…';
        }
        if (activePostId) {
            renderRow({
                completed: 0,
                failed: 0,
                total: 0,
                status: 'cancelled',
                message: '翻译已中止。'
            });
        }
        request('inlineamp_cancel_translation', {}).then(function (data) {
            processing = false;
            window.clearTimeout(timer);
            window.clearTimeout(statusTimer);
            render(data);
        }).catch(function (error) {
            button.disabled = false;
            window.alert(error.message);
        });
    }

    document.querySelectorAll('.inlineamp-start-all').forEach(function (button) {
        button.addEventListener('click', function () {
            start(0);
        });
    });

    document.querySelectorAll('.inlineamp-translate-post').forEach(function (button) {
        button.addEventListener('click', function () {
            start(Number(button.getAttribute('data-post-id')));
        });
    });

    document.querySelectorAll('.inlineamp-row-cancel').forEach(function (button) {
        button.addEventListener('click', function () {
            cancelActive(button);
        });
    });

    document.querySelectorAll('.inlineamp-cancel-translation').forEach(function (button) {
        button.addEventListener('click', function () {
            cancelActive(button);
        });
    });

    var progressText = document.getElementById('inlineamp-progress-text');
    if (progressText) {
        request('inlineamp_translation_status', {}).then(function (data) {
            render(data);
            if (data.queue.status === 'running') {
                processNext();
                pollStatus();
            } else if (data.queue.status === 'cancelling') {
                processNext();
                pollStatus();
            }
        }).catch(function () {
            // The status request is advisory; actions remain available.
        });
    }
}());
