// Live search using fetch()
const form = document.getElementById('searchForm');
const results = document.getElementById('results');
let typingTimer;

async function loadResults() {
    const params = new URLSearchParams(new FormData(form)).toString();

    try {
        const response = await fetch('search.php?' + params);

        // session expired, go to login
        if (response.redirected) {
            window.location.href = response.url;
            return;
        }
        if (!response.ok) {
            throw new Error('Server error');
        }

        results.innerHTML = await response.text();
        history.replaceState(null, '', 'catalogue.php?' + params);
    } catch (error) {
        results.innerHTML = '<p class="message">Could not load items. Please try again.</p>';
    }
}

form.addEventListener('submit', function (event) {
    event.preventDefault();
    loadResults();
});

form.category.addEventListener('change', loadResults);
form.sort.addEventListener('change', loadResults);

// wait until user stops typing
form.q.addEventListener('input', function () {
    clearTimeout(typingTimer);
    typingTimer = setTimeout(loadResults, 400);
});
