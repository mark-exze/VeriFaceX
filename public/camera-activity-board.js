const quest = document.querySelector('#cameraQuest');

if (quest) {
    const rounds = [...quest.querySelectorAll('[data-round]')];
    const progress = quest.querySelector('#questProgress');
    const progressText = quest.querySelector('#questProgressText');
    const back = quest.querySelector('[data-back]');
    const next = quest.querySelector('[data-next]');
    const submit = quest.querySelector('[data-submit]');
    const navigationStatus = quest.querySelector('[data-navigation-status]');
    const answerFields = 'select[data-card]';
    let current = 0;
    let tabReports = Promise.resolve();
    let submitting = false;

    document.addEventListener('visibilitychange', () => {
        if (!document.hidden || submitting) return;
        const body = new URLSearchParams({ _token: quest.elements._token.value });
        tabReports = tabReports.then(() => fetch(quest.dataset.tabExit, {
            method: 'POST',
            body,
            keepalive: true,
        })).catch(() => {});
    });

    function showRound(index, focus = true) {
        current = index;
        rounds.forEach((round, position) => { round.hidden = position !== index; });
        back.disabled = index === 0;
        next.hidden = index === rounds.length - 1;
        submit.hidden = !next.hidden;
        navigationStatus.textContent = '';
        if (focus) rounds[index].scrollIntoView({ block: 'start' });
        if (focus) rounds[index].querySelector('h2').focus();
    }

    function updateProgress() {
        const answered = [...quest.querySelectorAll(answerFields)].filter((field) => field.value !== '').length;
        progress.value = answered;
        progressText.textContent = answered + ' of ' + progress.max + ' answered';
    }

    function mountBoard(round) {
        const board = round.querySelector('.quest-board');
        const bank = board.querySelector('[data-bank]');
        const status = board.querySelector('[data-board-status]');
        const targets = [...board.querySelectorAll('[data-target]')];
        const fields = [...round.querySelectorAll('select[data-card]')];
        let selected = null;

        function select(card) {
            selected?.setAttribute('aria-pressed', 'false');
            selected = card;
            selected?.setAttribute('aria-pressed', 'true');
        }

        function place(card, target) {
            const field = fields.find((item) => item.id === card.dataset.cardKey);
            const value = target.dataset.target;
            const previous = fields.find((item) => item !== field && item.value === value);
            if (round.dataset.unique === 'true' && previous) {
                previous.value = '';
                bank.append(board.querySelector('[data-card-key="' + previous.id + '"]'));
            }
            field.value = value;
            target.querySelector('[data-placed]').append(card);
            select(null);
            updateProgress();
            navigationStatus.textContent = '';
            status.textContent = card.textContent + ' placed in ' + target.querySelector('button').textContent + '.';
            card.focus();
        }

        for (const field of fields) {
            const card = document.createElement('button');
            card.type = 'button';
            card.draggable = true;
            card.dataset.cardKey = field.id;
            card.textContent = field.dataset.card;
            card.setAttribute('aria-pressed', 'false');
            card.addEventListener('click', () => {
                select(selected === card ? null : card);
                status.textContent = selected ? 'Choose a destination for ' + card.textContent + '.' : '';
            });
            card.addEventListener('dragstart', (event) => {
                select(card);
                event.dataTransfer.setData('text/plain', field.id);
            });
            const destination = targets.find((target) => target.dataset.target === field.value);
            (destination?.querySelector('[data-placed]') ?? bank).append(card);
            field.required = false;
        }
        for (const target of targets) {
            target.querySelector('button').addEventListener('click', () => {
                if (selected) place(selected, target);
                else status.textContent = 'Select a card first.';
            });
            target.addEventListener('dragover', (event) => {
                if (!selected) return;
                event.preventDefault();
                target.classList.add('is-over');
            });
            target.addEventListener('dragleave', (event) => {
                if (!target.contains(event.relatedTarget)) target.classList.remove('is-over');
            });
            target.addEventListener('drop', (event) => {
                event.preventDefault();
                target.classList.remove('is-over');
                if (selected?.dataset.cardKey === event.dataTransfer.getData('text/plain')) place(selected, target);
            });
        }
        round.querySelectorAll('.quest-field label, .quest-field select').forEach((element) => { element.hidden = true; });
        board.hidden = false;
    }

    function remaining(round) {
        return [...round.querySelectorAll(answerFields)].filter((field) => field.value === '');
    }

    function complete(round) {
        const unanswered = remaining(round);
        if (!unanswered.length) return true;
        navigationStatus.textContent = unanswered.length + ' task(s) still need an answer in this round.';
        const field = unanswered[0];
        const control = round.querySelector('[data-card-key="' + field.id + '"]');
        control?.focus();
        return false;
    }

    rounds.forEach(mountBoard);
    quest.addEventListener('submit', (event) => {
        const incomplete = rounds.findIndex((round) => remaining(round).length);
        if (incomplete === -1) {
            event.preventDefault();
            if (submitting) return;
            submitting = true;
            submit.disabled = true;
            tabReports.then(() => quest.submit());
            return;
        }
        event.preventDefault();
        showRound(incomplete);
        complete(rounds[incomplete]);
    });
    back.addEventListener('click', () => showRound(current - 1));
    next.addEventListener('click', () => {
        if (complete(rounds[current])) showRound(current + 1);
    });

    quest.querySelector('.quest-progress').hidden = false;
    quest.querySelector('.quest-actions').hidden = false;
    updateProgress();
    const errorRound = rounds.findIndex((round) => round.querySelector('[role="alert"]'));
    showRound(Math.max(0, errorRound), false);
}
