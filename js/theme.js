(function () {
    'use strict';

    var scrollTop = document.querySelector('.scrolltop-wrap');
    var scrollTopButton = document.querySelector('.go-top');

    if (scrollTop) {
        var updateScrollTop = function () {
            var visible = window.scrollY > 300;
            scrollTop.style.opacity = visible ? '1' : '0';
            scrollTop.style.visibility = visible ? 'visible' : 'hidden';
        };

        window.addEventListener('scroll', updateScrollTop, { passive: true });
        updateScrollTop();
    }

    if (scrollTopButton) {
        scrollTopButton.addEventListener('click', function () {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        });
    }

    document.querySelectorAll('.likes-form').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            event.preventDefault();

            var button = form.querySelector('.likes-button');
            if (!button || button.disabled || typeof window.inlineampTheme === 'undefined') {
                return;
            }

            var data = new FormData(form);
            data.append('_ajax_nonce', window.inlineampTheme.likeNonce);
            button.disabled = true;

            window.fetch(window.inlineampTheme.ajaxUrl, {
                method: 'POST',
                credentials: 'same-origin',
                body: data
            })
                .then(function (response) {
                    if (!response.ok) {
                        throw new Error('Request failed');
                    }
                    return response.json();
                })
                .then(function (response) {
                    if (typeof response.likes === 'undefined') {
                        throw new Error('Request failed');
                    }

                    var likes = String(response.likes);
                    button.textContent = likes;
                    button.classList.add('likes-button-active');
                    document.querySelectorAll('.post-like-count').forEach(function (count) {
                        count.textContent = likes;
                    });
                })
                .catch(function () {
                    window.alert('Unable to update likes. Please try again.');
                })
                .finally(function () {
                    button.disabled = false;
                });
        });
    });
}());
