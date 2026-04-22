<?php
/** @var string $api_key */
/** @var string $page_url */
/** @var int $total_posts */
/** @var int $total_completed */
/** @var int $total_percentage */
/** @var bool $completed */
/** @var array $post_types */
/** @var array $selected_post_types */
/** @var string $default_post_type */
/** @var int $default_post_type_count */
/** @var string $custom_field_key */
/** @var array $language_setup */
?>
    <div class="wrap sc-migrate sc-migrate-wizard" id="sc-migrate" data-step="setup">
        <div class="sc-stepper" aria-label="Migration steps">
            <span class="sc-stepper__item is-active" data-step-name="setup">Setup</span>
            <span class="sc-stepper__separator">›</span>
            <span class="sc-stepper__item" data-step-name="content">Content</span>
            <span class="sc-stepper__separator">›</span>
            <span class="sc-stepper__item" data-step-name="language">Language</span>
            <span class="sc-stepper__separator">›</span>
            <span class="sc-stepper__item" data-step-name="import">Import</span>
        </div>

        <section id="sc-step-setup">
            <div class="sc-page-heading">
                <h1>StoryChief Migrate</h1>
                <p>Import your WordPress content into StoryChief as articles.</p>
            </div>

            <div class="sc-card">
                <div class="sc-card__header">
                    <h2>About this tool</h2>
                </div>
                <div class="sc-card__body">
                    <p>
                        The StoryChief Migrate plugin helps you import existing WordPress content into your StoryChief workspace.
                        Read more about it in our <a href="https://help.storychief.io/en/articles/9005699-import-articles-from-wordpress-into-storychief" target="_blank">help article</a>.
                    </p>
                    <ul class="sc-list">
                        <li>Select multiple post types to import at once</li>
                        <li>Configure how multilingual content is handled</li>
                        <li>Map WordPress post types to StoryChief using custom fields</li>
                        <li>Review your configuration before starting the import</li>
                    </ul>
                    <p>
                        The import process will create articles in StoryChief while preserving your original WordPress content.
                    </p>
                </div>
            </div>

            <form action="#" method="post" id="sc-form-setup">
                <div class="sc-card">
                    <div class="sc-card__header">
                        <h2>Connection</h2>
                    </div>
                    <div class="sc-card__body">
                        <label class="sc-field">
                            <span><?php esc_html_e('StoryChief API Key', 'storychief-migrate'); ?></span>
                            <span class="sc-secret-field">
                                <input type="password" name="api_key" id="api_key" class="regular-text" autocomplete="off" placeholder="<?php esc_attr_e('Enter your StoryChief API key', 'storychief-migrate'); ?>">
                                <button type="button" class="button sc-visibility-toggle" data-target="api_key" aria-label="<?php esc_attr_e('Show API key', 'storychief-migrate'); ?>" aria-pressed="false">
                                    <span class="dashicons dashicons-visibility" aria-hidden="true"></span>
                                </button>
                            </span>
                        </label>
                        <p class="description">
                            Find your API key in
                            <a href="https://app.storychief.io/dashboard/account/api" target="_blank" rel="noreferrer noopener">StoryChief API settings</a>.
                        </p>
                    </div>
                </div>

                <div class="sc-error update-message notice inline notice-warning notice-alt" hidden>
                    <p>Sorry, the API-key you entered is incorrect.</p>
                </div>

                <p class="submit">
                    <button type="submit" name="submit" id="submit" class="button button-primary">
                        <?php esc_attr_e('Configure import', 'storychief-migration'); ?>
                    </button>
                </p>
            </form>
        </section>
        <section id="sc-step-content" hidden>
            <form id="sc-form-content" method="post">
                <div class="sc-page-heading">
                    <h1>Choose Content</h1>
                    <p>Select what to import and where it should be connected in StoryChief.</p>
                </div>
                <div class="sc-card">
                    <div class="sc-card__header">
                        <h2>Content</h2>
                    </div>
                    <div class="sc-card__body">
                        <p>
                            <?php
                            printf(
                                wp_kses(
                                    __('By default, the post type "%1$s" will be imported for %2$s items. If you want to import other content types, you can follow the setup guide in the %3$sMultipost setup%4$s below.', 'storychief-migrate'),
                                    [
                                        'a' => [
                                            'href' => [],
                                            'class' => [],
                                        ],
                                    ]
                                ),
                                esc_html(isset($post_types[$default_post_type]) ? $post_types[$default_post_type]->labels->name : $default_post_type),
                                esc_html(number_format_i18n($default_post_type_count)),
                                '<a href="#sc-multipost-setup" class="sc-multipost-setup-link">',
                                '</a>'
                            );
                            ?>
                        </p>
                    </div>
                </div>
                <div class="sc-card">
                    <div class="sc-card__header">
                        <h2>Destination</h2>
                    </div>
                    <div class="sc-card__body">
                        <label class="sc-field" for="destination_id">
                            <span><?php esc_html_e('Select a destination', 'storychief-migrate'); ?></span>
                        </label>
                        <select id="destination_id" name="destination_id">
                            <option value="">Please select a destination</option>
                        </select>
                        <div class="sc-callout sc-callout--warning" id="sc-destination-url-warning" hidden>
                            The chosen destination doesn't seem to match with the website's URL. Proceed at your own risk.
                        </div>
                    </div>
                </div>
                <details class="sc-card sc-details" id="sc-multipost-setup">
                    <summary class="sc-card__header">
                        <span>Multipost setup (optional)</span>
                    </summary>
                    <div class="sc-card__body">
                        <div class="sc-callout sc-callout--info">
                            <strong>Setup guide:</strong> Before importing multiple post types, create an auto-complete custom field in StoryChief and paste its field API key below.
                            <a href="https://help.storychief.io/en/articles/3641070-publishing-to-multiple-wordpress-post-types" target="_blank" rel="noreferrer noopener">Learn about post types</a>.
                        </div>

                        <details class="sc-details" id="sc-multipost-guide">
                            <summary>
                                <span>Setup guide</span>
                            </summary>
                        <p>Before importing multiple post types, a custom field needs to be created in StoryChief.</p>
                        <ol>
                            <li>Go to Custom Fields settings and click "Add Custom Field".</li>
                            <li>In the field type selector, choose "Auto-complete". This results in a clean dropdown menu with a search option. Fill in the field information:</li>
                            <ul>
                                <li><strong>Name =</strong> Post type</li>
                                <li><strong>Available on =</strong> Articles</li>
                                <li><strong>Options =</strong> Match the label & values from the Post Types table below</li>
                                <li>Copy the Field API key to paste it below</li>
                            </ul>
                        </ol>
                        <p>Example:</p>
                        <img src="https://d37oebn0w9ir6a.cloudfront.net/account_46233/screenshot-2026-04-14-at-200025_343ce5b79378114b558a5630623ab846.jpg" width="600px" height=auto>
                        </details>

                        <div class="sc-subsection">
                            <h3>Post Types</h3>
                            <p>Select one or more WordPress post types to include in the migration.</p>
                            <div class="sc-table-wrap">
                                <table class="wp-list-table widefat striped sc-settings-table">
                                    <thead>
                                    <tr>
                                        <th class="sc-checkbox-column">Select</th>
                                        <th>Label</th>
                                        <th>Slug</th>
                                        <th>Singular label</th>
                                        <th class="sc-number-column">Items</th>
                                    </tr>
                                    </thead>
                                    <tbody>
                                    <?php foreach ($post_types as $post_type): ?>
                                        <tr>
                                            <td>
                                                <label>
                                                    <input
                                                        type="checkbox"
                                                        name="post_types[]"
                                                        value="<?php echo esc_attr($post_type->name); ?>"
                                                        <?php checked(in_array($post_type->name, $selected_post_types, true)); ?>
                                                    >
                                                    <span class="screen-reader-text"><?php echo esc_html($post_type->labels->singular_name); ?></span>
                                                </label>
                                            </td>
                                            <td><?php echo esc_html($post_type->labels->name); ?></td>
                                            <td><code><?php echo esc_html($post_type->name); ?></code></td>
                                            <td><?php echo esc_html($post_type->labels->singular_name); ?></td>
                                            <td class="sc-number-column"><?php echo esc_html(\StoryChiefMigrate\Admin::get_post_type_count($post_type->name)); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <p class="description sc-post-types-error" hidden>
                                Please select at least one post type before continuing.
                            </p>
                        </div>

                        <div class="sc-subsection">
                            <label class="sc-field" for="custom_field_key">
                                <span>Custom field key</span>
                            </label>
                            <span class="sc-secret-field">
                                <input
                                    type="password"
                                    class="regular-text"
                                    name="custom_field_key"
                                    id="custom_field_key"
                                    value="<?php echo esc_attr($custom_field_key); ?>"
                                    autocomplete="off"
                                >
                                <button type="button" class="button sc-visibility-toggle" data-target="custom_field_key" aria-label="<?php esc_attr_e('Show custom field key', 'storychief-migrate'); ?>" aria-pressed="false">
                                    <span class="dashicons dashicons-visibility" aria-hidden="true"></span>
                                </button>
                            </span>
                            <p class="description">
                                Use this StoryChief custom field to store the originating WordPress post type slug.
                            </p>
                        </div>
                    </div>
                </details>

                <p class="submit">
                    <button type="button" class="button sc-back-button" data-target-step="setup">
                        <?php esc_attr_e('Back', 'storychief-migration'); ?>
                    </button>
                    <span id="sc-content-next-wrapper" title="<?php esc_attr_e('Please select a destination.', 'storychief-migrate'); ?>">
                        <button type="submit" name="submit" id="sc-content-next" class="button button-primary" disabled>
                            <?php esc_attr_e('Next', 'storychief-migration'); ?>
                        </button>
                    </span>
                </p>
            </form>
        </section>
        <section id="sc-step-language" hidden>
            <form id="sc-form-language" method="post">
                <div class="sc-page-heading">
                    <h1>Language Settings</h1>
                    <p>Review how languages will be sent to StoryChief.</p>
                </div>

                <details class="sc-card sc-details" open>
                    <summary class="sc-card__header">
                        <span>Language settings</span>
                    </summary>
                    <div class="sc-card__body">
                        <p>
                            <?php if ($language_setup['source'] !== 'WordPress'): ?>
                                Detected <strong id="sc-language-source"><?php echo esc_html($language_setup['source']); ?></strong>. Each post will be imported using its own language.
                            <?php else: ?>
                                No multilingual plugin detected. Articles will be imported in the current site language.
                                <span id="sc-language-source" hidden>WordPress</span>
                            <?php endif; ?>
                        </p>
                        <div class="sc-table-wrap">
                            <table class="wp-list-table widefat striped sc-settings-table" id="sc-language-table">
                                <thead>
                                <tr>
                                    <th>Label</th>
                                    <th>Code</th>
                                    <th>Locale</th>
                                </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($language_setup['languages'] as $language): ?>
                                    <tr>
                                        <td><?php echo esc_html($language['label']); ?></td>
                                        <td><code><?php echo esc_html($language['code']); ?></code></td>
                                        <td><code><?php echo esc_html($language['locale']); ?></code></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </details>

                <p class="submit">
                    <button type="button" class="button sc-back-button" data-target-step="content">
                        <?php esc_attr_e('Back', 'storychief-migration'); ?>
                    </button>
                    <button type="submit" name="submit" id="submit" class="button button-primary">
                        <?php esc_attr_e('Next', 'storychief-migration'); ?>
                    </button>
                </p>
            </form>
        </section>
        <section id="sc-step-import" hidden>
            <form id="sc-run-form" method="post">
                <div class="sc-page-heading">
                    <h1>Review & Import</h1>
                    <p>Start importing your selected WordPress content into StoryChief.</p>
                </div>

                <div class="sc-card">
                    <div class="sc-card__header">
                        <h2>Ready to import</h2>
                    </div>
                    <div class="sc-card__body">
                        <div class="sc-callout sc-callout--warning">
                            <strong>Important:</strong> This process creates new articles in StoryChief. Keep this tab open until the import is complete.
                        </div>
                        <div class="sc-import-overview">
                            <div class="sc-subsection">
                                <h3>Content</h3>
                                <ul class="sc-list" id="sc-import-summary-post-types"></ul>
                            </div>
                            <div class="sc-subsection">
                                <h3>Language</h3>
                                <p id="sc-import-summary-language"></p>
                            </div>
                            <div class="sc-subsection">
                                <h3>Destination</h3>
                                <p id="sc-import-summary-destination"></p>
                            </div>
                        </div>
                        <p class="submit">
                            <button type="button" class="button sc-back-button" data-target-step="language">
                                <?php esc_attr_e('Back', 'storychief-migration'); ?>
                            </button>
                            <button type="submit" name="submit" id="submit" class="button button-primary">
                                <?php esc_attr_e('Run migration', 'storychief-migration'); ?>
                            </button>
                        </p>
                    </div>
                </div>
            </form>
            <div id="sc-run-progress" hidden>
                <div class="sc-page-heading">
                    <h1>Importing Content <span class="dashicons dashicons-image-rotate"></span></h1>
                    <p>Please do not close this tab while we migrate your existing articles into StoryChief.</p>
                </div>

                <div class="sc-card">
                    <div class="sc-card__header">
                        <h2>Import Progress</h2>
                        <span id="sc-progress-label"><?= ceil($total_percentage); ?>%</span>
                    </div>
                    <div class="sc-card__body">
                        <progress id="sc-progress-bar" max="<?= $total_posts; ?>" value="<?= $total_completed; ?>"></progress>

                        <div class="sc-stat-grid">
                            <div class="sc-stat">
                                <span>Total posts</span>
                                <strong id="sc-run-total-posts">?</strong>
                            </div>
                            <div class="sc-stat">
                                <span>Completed</span>
                                <strong id="sc-run-total-completed">?</strong>
                            </div>
                            <div class="sc-stat">
                                <span>Success</span>
                                <strong id="sc-run-total-success">?</strong>
                            </div>
                            <div class="sc-stat">
                                <span>Failed</span>
                                <strong id="sc-run-total-failed">?</strong>
                            </div>
                        </div>

                        <div class="update-message notice inline notice-warning notice-alt" hidden id="sc-progress-error"></div>
                        <div class="sc-run-errors" id="sc-run-errors" hidden>
                            <h2>Recent errors</h2>
                            <ul class="sc-list" id="sc-run-errors-list"></ul>
                        </div>

                        <p class="submit" id="sc-import-actions" hidden>
                            <button type="button" class="button button-primary" id="sc-retry-failed-posts">
                                <?php esc_html_e('Retry failed content', 'storychief-migrate'); ?>
                            </button>
                            <button type="button" class="button" id="sc-reset-import">
                                <?php esc_html_e('Reset import', 'storychief-migrate'); ?>
                            </button>
                        </p>
                    </div>
                </div>
            </div>
        </section>
    </div>
