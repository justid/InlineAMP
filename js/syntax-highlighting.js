(function () {
    'use strict';

    var config = window.inlineampSyntaxHighlighting;
    var languageAliases = {
        c: 'c',
        'c++': 'c',
        cpp: 'c',
        cplusplus: 'c',
        go: 'go',
        golang: 'go',
        html: 'html',
        htm: 'html',
        js: 'js',
        javascript: 'js',
        ts: 'js',
        typescript: 'js',
        py: 'py',
        python: 'py',
        sql: 'sql',
        json: 'json'
    };

    if (!config || !config.coreUrl || !config.detectUrl || !config.languagesUrl) {
        return;
    }

    function normalizeLanguage(language) {
        var normalized = String(language || '').trim().toLowerCase();
        return languageAliases[normalized] || '';
    }

    function languageFromClasses(element) {
        var classes = Array.from(element.classList || []);
        var serializedClasses = element.getAttribute('class') || '';
        var index;
        var match;

        for (index = 0; index < classes.length; index += 1) {
            match = classes[index].match(/^(?:language-|lang-|shj-lang-)([a-z0-9+#.-]+)$/i);
            if (match) {
                return normalizeLanguage(match[1]);
            }
        }

        for (index = 0; index < classes.length; index += 1) {
            match = classes[index].match(/^brush\s*:\s*([a-z0-9+#.-]+)/i);
            if (match) {
                return normalizeLanguage(match[1]);
            }
        }

        match = serializedClasses.match(/\bbrush\s*:\s*([a-z0-9+#.-]+)/i);
        if (match) {
            return normalizeLanguage(match[1]);
        }

        return '';
    }

    function explicitLanguage(element) {
        var candidates = [element, element.parentElement];
        var index;
        var language;

        for (index = 0; index < candidates.length; index += 1) {
            if (!candidates[index]) {
                continue;
            }

            language = normalizeLanguage(
                candidates[index].getAttribute('data-language') ||
                candidates[index].getAttribute('data-lang')
            ) || languageFromClasses(candidates[index]);

            if (language) {
                return language;
            }
        }

        return '';
    }

    function looksLikeJson(source) {
        var value = source.trim();

        if (!value || !/^[\[{]/.test(value)) {
            return false;
        }

        try {
            JSON.parse(value);
            return true;
        } catch (error) {
            return false;
        }
    }

    function looksLikeCpp(source) {
        return /#\s*include\s*[<"].*(?:iostream|vector|string|algorithm).*?[>"]|\bstd\s*::|\b(?:cout|cin|template|constexpr|namespace)\b/.test(source);
    }

    function detectSupportedLanguage(source, detectLanguage) {
        var trimmedSource = source.trim();
        var detectedLanguage;

        if (looksLikeJson(source)) {
            return 'json';
        }

        if (looksLikeCpp(source)) {
            return 'c';
        }

        if (/#\s*include\b|\b(?:char|double|float|int|long|short|unsigned|void)\s+[a-z_]\w*\s*\([^)]*\)\s*(?:\{|;)/i.test(source)) {
            return 'c';
        }

        if (/^(?:<!doctype|<\?xml|<\/?[a-z][^>]*>)/im.test(trimmedSource)) {
            return 'html';
        }

        if (/^(?:#!.*\bpython|(?:\s*)(?:def|class)\s+[a-z_]\w*(?:\s*\(|\s*:)|from\s+\S+\s+import|import\s+\w+)/im.test(trimmedSource)) {
            return 'py';
        }

        if (/^(?:\s*)package\s+[a-z_]\w*/im.test(trimmedSource)) {
            return 'go';
        }

        if (/\b(?:const|let|var|function|console|document|window)\b|=>/.test(trimmedSource)) {
            return 'js';
        }

        detectedLanguage = normalizeLanguage(detectLanguage(source));
        if (detectedLanguage) {
            return detectedLanguage;
        }

        return 'c';
    }

    function highlightCodeBlocks() {
        return Promise.all([
            import(config.coreUrl),
            import(config.detectUrl)
        ]).then(function (modules) {
            var highlighter = modules[0];
            var detectLanguage = modules[1].detectLanguage;

            highlighter.setLoader(function (language) {
                return import(config.languagesUrl + encodeURIComponent(language) + '.js')
                    .catch(function (error) {
                        console.error('InlineAMP: unable to load speed-highlight language "' + language + '".', error);
                        throw error;
                    });
            });

            return Promise.all(
                Array.from(document.querySelectorAll('.article-content code')).map(function (element) {
                    var source = element.textContent;
                    var language = explicitLanguage(element) || detectSupportedLanguage(source, detectLanguage);

                    if (!language) {
                        return;
                    }

                    return highlighter.highlightElement(element, language, {
                        block: element.closest('pre') !== null
                    });
                })
            );
        }).catch(function (error) {
            console.error('InlineAMP: speed-highlight could not highlight article code.', error);
        });
    }

    highlightCodeBlocks();
}());
