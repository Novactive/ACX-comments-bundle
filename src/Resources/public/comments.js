(function () {
    document.querySelectorAll('[data-comments-url]').forEach(function (root) {
        const url = root.dataset.commentsUrl;

        async function load(options) {
            const response = await fetch(url, Object.assign({ credentials: 'same-origin' }, options));
            // 422 et 429 renvoient le formulaire avec ses erreurs.
            if (!response.ok && ![422, 429].includes(response.status)) {
                throw new Error('HTTP ' + response.status);
            }
            // Commentaires désactivés pour ce type de contenu.
            if (response.status === 204) {
                root.remove();
                return;
            }
            root.innerHTML = await response.text();
            // Après une erreur sur une réponse, replacer le formulaire sous le bon commentaire.
            const parent = root.querySelector('[name$="[parent]"]').value;
            if (parent) { replyTo(parent); }
        }

        function replyTo(id) {
            const box = root.querySelector('[data-comment-form]');
            const target = id && root.querySelector('#comment-' + CSS.escape(id));
            root.querySelector('[name$="[parent]"]').value = target ? id : '';
            root.querySelector('[data-cancel-reply]').hidden = !target;
            box.querySelector('h2').textContent = target ? box.dataset.titleReply : box.dataset.title;
            if (target) { target.after(box); } else { root.append(box); }
        }

        root.addEventListener('click', function (event) {
            const reply = event.target.closest('[data-reply-to]');
            if (reply) {
                replyTo(reply.dataset.replyTo);
                root.querySelector('textarea').focus();
            } else if (event.target.closest('[data-cancel-reply]')) {
                replyTo('');
            }
        });

        root.addEventListener('submit', async function (event) {
            event.preventDefault();
            const button = event.target.querySelector('[type="submit"]');
            button.disabled = true;
            try {
                await load({ method: 'POST', body: new FormData(event.target) });
                const status = root.querySelector('[role="status"]');
                if (status) { status.scrollIntoView({ block: 'center' }); }
            } catch (error) {
                button.disabled = false;
                window.console.error(error);
                button.textContent = root.dataset.errorSend;
            }
        });

        load().catch(function () {
            root.textContent = root.dataset.errorLoad;
        });
    });
})();
