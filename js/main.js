/** @global object window.wpStoryChiefMigrate */

document.addEventListener('DOMContentLoaded', () => {
    const scMigrate = document.getElementById('sc-migrate');

    if (scMigrate) {
        initMigrate();
    }

    function get_http_headers() {
        return {
            'Accept': 'application/json',
            'Content-Type': 'application/json',
            'Cache': 'no-cache',
            'X-WP-Nonce': window.wpStoryChiefMigrate.nonce,
        };
    }

    function initMigrate() {
        const rest_api_url = window.wpStoryChiefMigrate.rest_api_url;
        const site_url = window.wpStoryChiefMigrate.site_url || '';
        const http_headers = get_http_headers();
        const step1 = document.getElementById('sc-step-setup');
        const stepContent = document.getElementById('sc-step-content');
        const stepLanguage = document.getElementById('sc-step-language');
        const stepImport = document.getElementById('sc-step-import');

        /* === REUSABLE FUNCTIONS === */

        function get_api_key() {
            return document.getElementById('api_key').value;
        }

        function get_destination_id() {
            return document.getElementById('destination_id').value;
        }

        function get_custom_field_key() {
            return document.getElementById('custom_field_key').value;
        }

        function get_post_types() {
            return Array.from(document.querySelectorAll('input[name="post_types[]"]:checked'))
                .map((input) => input.value);
        }

        function get_url_match_parts(url) {
            if (!url) {
                return null;
            }

            try {
                const parsedUrl = new URL(url.includes('://') ? url : `https://${url}`);
                const host = parsedUrl.hostname.replace(/^www\./, '').toLowerCase();
                const path = parsedUrl.pathname.replace(/\/+$/, '');

                return {
                    host,
                    path: path === '/' ? '' : path,
                };
            } catch (error) {
                return null;
            }
        }

        function urls_match(firstUrl, secondUrl) {
            const first = get_url_match_parts(firstUrl);
            const second = get_url_match_parts(secondUrl);

            if (!first || !second || first.host !== second.host) {
                return false;
            }

            return first.path === second.path || !first.path || !second.path;
        }

        function prefill_matching_destination(select, destinations) {
            const matchingDestination = destinations.find((destination) => {
                return urls_match(site_url, destination.url || destination.name);
            });

            if (matchingDestination) {
                select.value = matchingDestination.id;
            }
        }

        function update_destination_warning(select) {
            const warning = document.getElementById('sc-destination-url-warning');
            const selectedOption = select.options[select.selectedIndex];
            const selectedUrl = selectedOption ? selectedOption.dataset.url : '';

            warning.hidden = !select.value || urls_match(site_url, selectedUrl || selectedOption.text);
            update_content_next_state(select);
        }

        function update_content_next_state(destinationSelect = document.getElementById('destination_id')) {
            const nextButton = document.getElementById('sc-content-next');
            const nextWrapper = document.getElementById('sc-content-next-wrapper');
            const needsDestination = !destinationSelect.value;

            nextButton.disabled = needsDestination;
            nextButton.toggleAttribute('disabled', needsDestination);
            nextWrapper.title = needsDestination ? 'Please select a destination.' : '';
        }

        function render_overview(postTypesList, languageSummary, destinationSummary) {
            const destinationSelect = document.getElementById('destination_id');
            const selectedDestination = destinationSelect.options[destinationSelect.selectedIndex];
            const languageSource = document.querySelector('#sc-language-source');
            const languageRows = Array.from(document.querySelectorAll('#sc-language-table tbody tr'));

            postTypesList.replaceChildren();

            document.querySelectorAll('input[name="post_types[]"]:checked').forEach((input) => {
                const row = input.closest('tr');
                const cells = row ? row.querySelectorAll('td') : [];
                const label = cells[1] ? cells[1].textContent.trim() : input.value;
                const slug = cells[2] ? cells[2].textContent.trim() : input.value;
                const count = cells[4] ? cells[4].textContent.trim() : '0';
                const item = document.createElement('li');

                item.textContent = `${label} (${slug}): ${count}`;
                postTypesList.appendChild(item);
            });

            const languageLabels = languageRows.map((row) => {
                const cells = row.querySelectorAll('td');
                const label = cells[0] ? cells[0].textContent.trim() : '';
                const code = cells[1] ? cells[1].textContent.trim() : '';

                return [label, code ? `(${code})` : ''].filter(Boolean).join(' ');
            }).filter(Boolean);

            languageSummary.textContent = languageLabels.length
                ? `${languageSource ? languageSource.textContent.trim() : 'WordPress'}: ${languageLabels.join(', ')}`
                : 'Current site language';
            destinationSummary.textContent = selectedDestination && destinationSelect.value
                ? selectedDestination.textContent.trim()
                : 'No destination selected';
        }

        function render_import_summary() {
            render_overview(
                document.getElementById('sc-import-summary-post-types'),
                document.getElementById('sc-import-summary-language'),
                document.getElementById('sc-import-summary-destination')
            );
        }

        function set_wizard_step(stepName) {
            scMigrate.setAttribute('data-step', stepName);

            const steps = Array.from(scMigrate.querySelectorAll('.sc-stepper__item'));
            const currentIndex = steps.findIndex((step) => step.dataset.stepName === stepName);

            steps.forEach((step, index) => {
                step.classList.toggle('is-active', index === currentIndex);
                step.classList.toggle('is-complete', currentIndex > index);
            });
        }

        function render_recent_errors(errors) {
            const wrapper = document.getElementById('sc-run-errors');
            const list = document.getElementById('sc-run-errors-list');

            list.innerHTML = '';

            if (!errors || !errors.length) {
                wrapper.hidden = true;
                return;
            }

            errors.forEach((entry) => {
                const item = document.createElement('li');
                const suffix = [entry.code, entry.type].filter(Boolean).join(' · ');
                const title = entry.title || `Post #${entry.id}`;

                if (entry.edit_url) {
                    const link = document.createElement('a');
                    link.href = entry.edit_url;
                    link.textContent = title;
                    item.appendChild(link);
                } else {
                    item.appendChild(document.createTextNode(title));
                }

                item.appendChild(document.createTextNode(`: ${entry.message || 'Unknown error'}${suffix ? ` (${suffix})` : ''}`));
                list.appendChild(item);
            });

            wrapper.hidden = false;
        }

        async function connection_check() {
            const response = await fetch(rest_api_url + 'storychief/migrate/connection_check', {
                method: 'post',
                headers: http_headers,
                credentials: 'same-origin',
                body: JSON.stringify({
                    api_key: get_api_key(),
                }),
            });

            const json = await response.json();

            return json.data.success;
        }

        function show_setup_step() {
            set_wizard_step('setup');

            step1.hidden = false;
            stepContent.hidden = true;
            stepLanguage.hidden = true;
            stepImport.hidden = true;
        }

        function show_content_step() {
            set_wizard_step('content');

            step1.hidden = true;
            stepContent.hidden = false;
            stepLanguage.hidden = true;
            stepImport.hidden = true;
            update_content_next_state();

            fetch(rest_api_url + 'storychief/migrate/destinations', {
                method: 'post',
                headers: http_headers,
                credentials: 'same-origin',
                body: JSON.stringify({
                    api_key: get_api_key(),
                }),
            })
                .then((response) => response.json())
                .then((response) => {
                    const select = document.getElementById('destination_id');
                    const destinations = Array.isArray(response.data) ? response.data : [];

                    select.options.length = 1;
                    select.value = '';

                    destinations.forEach((destination) => {
                        const option = document.createElement('option');

                        option.value = destination.id;
                        option.innerText = destination.name;
                        option.dataset.url = destination.url || '';

                        select.appendChild(option);
                    });

                    prefill_matching_destination(select, destinations);
                    update_destination_warning(select);
                });
        }

        function show_language_step() {
            set_wizard_step('language');

            step1.hidden = true;
            stepContent.hidden = true;
            stepLanguage.hidden = false;
            stepImport.hidden = true;
        }

        function show_import_step() {
            set_wizard_step('import');
            render_import_summary();

            step1.hidden = true;
            stepContent.hidden = true;
            stepLanguage.hidden = true;
            stepImport.hidden = false;
        }

        document.getElementById('sc-form-setup').addEventListener('submit', async (event) => {
            event.preventDefault();

            const apiError = step1.querySelector('.sc-error');

            if (await connection_check()) {
                apiError.hidden = true;
                show_content_step();
            } else {
                apiError.hidden = false;
            }
        });

        document.getElementById('api_key').addEventListener('input', () => {
            step1.querySelector('.sc-error').hidden = true;
        });

        document.querySelectorAll('.sc-visibility-toggle').forEach((button) => {
            button.addEventListener('click', () => {
                const input = document.getElementById(button.dataset.target);
                const icon = button.querySelector('.dashicons');
                const isVisible = input.type === 'text';

                input.type = isVisible ? 'password' : 'text';
                button.setAttribute('aria-pressed', isVisible ? 'false' : 'true');
                button.setAttribute('aria-label', isVisible ? 'Show value' : 'Hide value');
                icon.classList.toggle('dashicons-visibility', isVisible);
                icon.classList.toggle('dashicons-hidden', !isVisible);
            });
        });

        document.getElementById('sc-form-content').addEventListener('submit', async (event) => {
            event.preventDefault();

            const destination_id = get_destination_id();
            const postTypeError = stepContent.querySelector('.sc-post-types-error');

            postTypeError.hidden = true;

            if (!get_post_types().length) {
                postTypeError.hidden = false;
                return;
            }

            if (destination_id) {
                show_language_step();
            }
        });

        document.getElementById('sc-form-language').addEventListener('submit', async (event) => {
            event.preventDefault();

            show_import_step();
        });

        ['input', 'change'].forEach((eventName) => {
            document.getElementById('destination_id').addEventListener(eventName, (event) => {
                update_destination_warning(event.target);
            });
        });

        document.querySelectorAll('.sc-multipost-setup-link').forEach((link) => {
            link.addEventListener('click', (event) => {
                const details = document.getElementById('sc-multipost-setup');

                if (!details) {
                    return;
                }

                event.preventDefault();
                details.open = true;
                details.scrollIntoView({
                    behavior: 'smooth',
                    block: 'start',
                });
            });
        });

        document.querySelectorAll('.sc-back-button').forEach((button) => {
            button.addEventListener('click', () => {
                const targetStep = button.dataset.targetStep;

                if (targetStep === 'setup') {
                    show_setup_step();
                }

                if (targetStep === 'content') {
                    show_content_step();
                }

                if (targetStep === 'language') {
                    show_language_step();
                }
            });
        });

        async function run_import({ retry_failed_only = false, reset_all = false } = {}) {
            const form = stepImport.querySelector('#sc-run-form');
            const progress = stepImport.querySelector('#sc-run-progress');

            const progress_bar = document.getElementById('sc-progress-bar');
            const progress_label = document.getElementById('sc-progress-label');
            const error = document.getElementById('sc-progress-error');
            const actions = document.getElementById('sc-import-actions');

            form.hidden = true;
            error.hidden = true;
            progress.hidden = false;
            progress.classList.remove('is-complete');
            actions.hidden = true;

            const api_key = get_api_key();
            const destination_id = get_destination_id();
            const post_types = get_post_types();
            const custom_field_key = get_custom_field_key();

            sessionStorage.setItem('storychief_migrate_api_key', api_key);
            sessionStorage.setItem('storychief_migrate_destination_id', destination_id);
            window.wpStoryChiefMigrate.completed = false;

            window.onbeforeunload = (event) => {
                if (!window.wpStoryChiefMigrate.completed) {
                    return window.confirm('Are you sure you want to leave?');
                }

                return false;
            };

            while (!window.wpStoryChiefMigrate.completed) {
                progress_label.hidden = false;
                progress_bar.hidden = false;
                error.hidden = true;

                const response = await fetch(rest_api_url + 'storychief/migrate/run', {
                    method: 'post',
                    headers: http_headers,
                    credentials: 'same-origin',
                    body: JSON.stringify({
                        api_key,
                        destination_id,
                        post_types,
                        custom_field_key,
                        language_mode: 'detect',
                        language: '',
                        retry_failed_only,
                        reset_all,
                    })
                });

                const json = await response.json();

                window.wpStoryChiefMigrate.completed = json.data.completed;  // Stop the script / loop if the value is true
                window.wpStoryChiefMigrate.total_posts = json.data.total_posts;
                window.wpStoryChiefMigrate.total_completed = json.data.total_completed;
                window.wpStoryChiefMigrate.total_failed = json.data.total_failed;
                window.wpStoryChiefMigrate.total_percentage = json.data.total_percentage;

                if (json.data.status >= 400) {
                    // Show the error message
                    error.replaceChildren();

                    const message = document.createElement('p');
                    message.textContent = json.message;
                    error.appendChild(message);
                    error.hidden = false;

                    if (json.data.status === 403) {
                        // Edge case: The api_key or destination is no longer available
                        progress_label.hidden = true;
                        progress_bar.hidden = true;
                        return false;
                    } else {
                        // Pause the request, maybe there where to many requests
                        await new Promise((resolve) => setTimeout(resolve, 60 * 1000));
                        progress_label.hidden = false;
                        progress_bar.hidden = false;
                    }
                } else {
                    error.hidden = true;
                    progress_bar.setAttribute('max', json.data.total_posts);
                    progress_bar.value = json.data.total_completed;
                    progress_label.innerText = Math.ceil(json.data.total_percentage) + '%';

                    document.getElementById('sc-run-total-posts').innerText = json.data.total_posts;
                    document.getElementById('sc-run-total-completed').innerText = json.data.total_completed;
                    document.getElementById('sc-run-total-success').innerText = Math.max(0, json.data.total_completed - json.data.total_failed);
                    document.getElementById('sc-run-total-failed').innerText = json.data.total_failed;
                    render_recent_errors(json.data.recent_errors);
                }

                // Delay the next request, to throttle the amount of requests per minute
                await new Promise((resolve) => setTimeout(resolve, 300));
            }

            window.onbeforeunload = null;
            progress.classList.add('is-complete');
            actions.hidden = false;
            document.getElementById('sc-retry-failed-posts').disabled = !window.wpStoryChiefMigrate.total_failed;
        }

        function reset_import_ui() {
            const form = stepImport.querySelector('#sc-run-form');
            const progress = stepImport.querySelector('#sc-run-progress');
            const progressBar = document.getElementById('sc-progress-bar');
            const progressLabel = document.getElementById('sc-progress-label');

            form.hidden = false;
            progress.hidden = true;
            progress.classList.remove('is-complete');
            progressBar.value = 0;
            progressLabel.textContent = '0%';
            document.getElementById('sc-progress-error').hidden = true;
            document.getElementById('sc-run-errors').hidden = true;
            document.getElementById('sc-import-actions').hidden = true;
        }

        document.getElementById('sc-run-form').addEventListener('submit', async (event) => {
            event.preventDefault();

            await run_import();
        });

        document.getElementById('sc-retry-failed-posts').addEventListener('click', async () => {
            await run_import({ retry_failed_only: true });
        });

        document.getElementById('sc-reset-import').addEventListener('click', async (event) => {
            const button = event.currentTarget;
            const error = document.getElementById('sc-progress-error');

            button.disabled = true;
            error.hidden = true;

            try {
                const response = await fetch(rest_api_url + 'storychief/migrate/reset', {
                    method: 'post',
                    headers: http_headers,
                    credentials: 'same-origin',
                    body: JSON.stringify({}),
                });
                const json = await response.json();

                if (!response.ok || !json.data) {
                    throw new Error(json.message || 'Unable to reset the import status.');
                }

                window.wpStoryChiefMigrate.completed = false;
                window.wpStoryChiefMigrate.total_posts = json.data.total_posts;
                window.wpStoryChiefMigrate.total_completed = json.data.total_completed;
                window.wpStoryChiefMigrate.total_failed = json.data.total_failed;
                window.wpStoryChiefMigrate.total_percentage = json.data.total_percentage;

                reset_import_ui();
                show_setup_step();
            } catch (resetError) {
                error.replaceChildren();

                const message = document.createElement('p');
                message.textContent = resetError.message;
                error.appendChild(message);
                error.hidden = false;
            } finally {
                button.disabled = false;
            }
        });
    }
});
