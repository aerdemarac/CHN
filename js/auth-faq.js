(function () {
    'use strict';

    const root = document.getElementById('auth-faq');
    if (!root) {
        return;
    }

    let data;
    try {
        data = JSON.parse(root.dataset.faq || '{}');
    } catch (err) {
        return;
    }

    const ui = data.ui || {};
    const items = Array.isArray(data.items) ? data.items : [];
    const lang = (document.documentElement.lang || 'en').slice(0, 2);
    const mobileQuery = window.matchMedia('(max-width: 480px)');

    function el(tag, className, text) {
        const node = document.createElement(tag);
        if (className) {
            node.className = className;
        }
        if (text !== undefined) {
            node.textContent = text;
        }
        return node;
    }

    function icon(name) {
        const node = el('span', 'auth-faq__icon auth-faq__icon--' + name);
        node.setAttribute('aria-hidden', 'true');
        return node;
    }

    function normalize(value) {
        let text = String(value || '');
        try {
            text = text.toLocaleLowerCase(lang);
        } catch (err) {
            text = text.toLowerCase();
        }
        return text.replace(/ı/g, 'i').normalize('NFD').replace(/[̀-ͯ]/g, '');
    }

    function paragraphs(text) {
        const fragment = document.createDocumentFragment();
        String(text || '').split('\n').forEach((line) => {
            if (line.trim() !== '') {
                fragment.appendChild(el('p', '', line));
            }
        });
        return fragment;
    }

    const bean = el('button', 'auth-faq__bean');
    bean.type = 'button';
    bean.setAttribute('aria-label', ui.open || '');
    bean.setAttribute('aria-expanded', 'false');
    bean.setAttribute('aria-controls', 'auth-faq-window');
    bean.appendChild(icon('question'));
    bean.appendChild(icon('close'));
    const tooltip = el('span', 'auth-faq__tooltip', ui.tooltip || '');
    tooltip.setAttribute('aria-hidden', 'true');
    bean.appendChild(tooltip);

    const win = el('section', 'auth-faq__window');
    win.id = 'auth-faq-window';
    win.setAttribute('role', 'dialog');
    win.setAttribute('aria-modal', 'true');
    win.setAttribute('aria-labelledby', 'auth-faq-title');

    const header = el('header', 'auth-faq__header');
    const info = el('div', 'auth-faq__header-info');
    const avatar = el('div', 'auth-faq__avatar');
    avatar.appendChild(icon('question'));
    const headerText = el('div');
    const title = el('h2', 'auth-faq__title', ui.title || '');
    title.id = 'auth-faq-title';
    headerText.appendChild(title);
    headerText.appendChild(el('p', 'auth-faq__subtitle', ui.subtitle || ''));
    info.appendChild(avatar);
    info.appendChild(headerText);
    const closeBtn = el('button', 'auth-faq__close');
    closeBtn.type = 'button';
    closeBtn.setAttribute('aria-label', ui.close || '');
    closeBtn.title = ui.close || '';
    closeBtn.appendChild(icon('close'));
    header.appendChild(info);
    header.appendChild(closeBtn);

    const body = el('div', 'auth-faq__body');
    body.setAttribute('aria-live', 'polite');

    const topics = el('div', 'auth-faq__topics');
    const topicsTitle = el('h3', 'auth-faq__topics-title', ui.topics || '');
    topicsTitle.id = 'auth-faq-topics-title';
    const topicList = el('ul', 'auth-faq__topic-list');
    topicList.setAttribute('aria-labelledby', 'auth-faq-topics-title');
    const empty = el('p', 'auth-faq__empty', ui.noResults || '');
    empty.setAttribute('role', 'status');
    empty.hidden = true;
    topics.appendChild(topicsTitle);
    topics.appendChild(topicList);
    topics.appendChild(empty);

    const entries = items.map((item) => {
        const li = el('li');
        const button = el('button', 'auth-faq__topic', item.question || '');
        button.type = 'button';
        button.addEventListener('click', () => ask(item));
        li.appendChild(button);
        topicList.appendChild(li);
        return {
            item: item,
            li: li,
            text: normalize([item.question, item.keywords, item.answer].join(' '))
        };
    });

    const footer = el('footer', 'auth-faq__footer');
    const form = el('form', 'auth-faq__search');
    form.setAttribute('role', 'search');
    const searchLabel = el('label', 'auth-faq__sr-only', ui.searchLabel || '');
    searchLabel.htmlFor = 'auth-faq-search';
    const search = el('input', 'auth-faq__search-input');
    search.type = 'search';
    search.id = 'auth-faq-search';
    search.autocomplete = 'off';
    search.maxLength = 100;
    search.placeholder = ui.searchPlaceholder || '';
    form.appendChild(searchLabel);
    form.appendChild(icon('search'));
    form.appendChild(search);
    footer.appendChild(form);
    footer.appendChild(el('p', 'auth-faq__disclaimer', ui.disclaimer || ''));

    win.appendChild(header);
    win.appendChild(body);
    win.appendChild(topics);
    win.appendChild(footer);
    root.appendChild(bean);
    root.appendChild(win);

    function addMessage(role, content) {
        const msg = el('div', 'auth-faq__msg auth-faq__msg--' + role);
        if (role === 'bot') {
            const msgAvatar = el('div', 'auth-faq__msg-avatar');
            msgAvatar.appendChild(icon('question'));
            msg.appendChild(msgAvatar);
        }
        const bubble = el('div', 'auth-faq__bubble');
        bubble.appendChild(content);
        msg.appendChild(bubble);
        body.appendChild(msg);
        return msg;
    }

    function ask(item) {
        const question = addMessage('user', paragraphs(item.question));
        const answer = paragraphs(item.answer);
        const links = Array.isArray(item.links) ? item.links : [];
        if (links.length > 0) {
            const actions = el('div', 'auth-faq__actions');
            links.forEach((link) => {
                const a = el('a', 'auth-faq__action' + (link.danger ? ' auth-faq__action--danger' : ''), link.label || '');
                a.href = link.href || '#';
                actions.appendChild(a);
            });
            answer.appendChild(actions);
        }
        addMessage('bot', answer);
        body.scrollTop += question.getBoundingClientRect().top - body.getBoundingClientRect().top - 16;
    }

    function filter() {
        const terms = normalize(search.value).split(/\s+/).filter(Boolean);
        let visible = 0;
        entries.forEach((entry) => {
            const match = terms.every((term) => entry.text.includes(term));
            entry.li.hidden = !match;
            if (match) {
                visible += 1;
            }
        });
        empty.hidden = visible > 0;
    }

    function focusables() {
        return Array.from(win.querySelectorAll('button, a[href], input')).filter((node) => !node.closest('[hidden]'));
    }

    let isOpen = false;
    let focusTimer = null;

    function open() {
        isOpen = true;
        win.classList.add('is-open');
        bean.classList.add('is-active');
        bean.setAttribute('aria-expanded', 'true');
        clearTimeout(focusTimer);
        focusTimer = setTimeout(() => (mobileQuery.matches ? closeBtn : search).focus(), 150);
    }

    function close() {
        isOpen = false;
        clearTimeout(focusTimer);
        win.classList.remove('is-open');
        bean.classList.remove('is-active');
        bean.setAttribute('aria-expanded', 'false');
        bean.focus();
    }

    addMessage('bot', paragraphs(ui.welcome));

    bean.addEventListener('click', () => (isOpen ? close() : open()));
    closeBtn.addEventListener('click', close);
    search.addEventListener('input', filter);
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        const first = entries.find((entry) => !entry.li.hidden);
        if (first && search.value.trim() !== '') {
            ask(first.item);
        }
    });

    document.addEventListener('keydown', (event) => {
        if (!isOpen) {
            return;
        }
        if (event.key === 'Escape') {
            event.preventDefault();
            close();
            return;
        }
        if (event.key === 'Tab') {
            const nodes = focusables();
            if (nodes.length === 0) {
                return;
            }
            const first = nodes[0];
            const last = nodes[nodes.length - 1];
            if (!win.contains(document.activeElement)) {
                event.preventDefault();
                first.focus();
            } else if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        }
    });
})();
