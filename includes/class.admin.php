<?php

namespace StoryChiefMigrate;

use WP_Error;
use WP_Query;

class Admin
{
    const OPTION_POST_TYPES = 'migrate_post_types';
    const OPTION_CUSTOM_FIELD_KEY = 'migrate_custom_field_key';
    const OPTION_PREFIX = 'storychief_';

    public static function admin_menu()
    {
        add_options_page(
            'StoryChief Migrate',
            'StoryChief Migrate',
            'manage_options',
            'storychief-migrate',
            array(
                Admin::class,
                'display_configuration_page'
            )
        );
    }

    public static function admin_json()
    {
        register_rest_route(
            'storychief/migrate',
            'connection_check',
            array(
                'methods' => 'POST',
                'callback' => [Rest::class, 'connection_check'],
                'permission_callback' => function () {
                    return current_user_can('manage_options');
                },
            )
        );
        register_rest_route(
            'storychief/migrate',
            'destinations',
            array(
                'methods' => 'POST',
                'callback' => [Rest::class, 'destinations'],
                'permission_callback' => function () {
                    return current_user_can('manage_options');
                },
            )
        );

        register_rest_route(
            'storychief/migrate',
            'run',
            array(
                'methods' => 'POST',
                'callback' => [Rest::class, 'run'],
                'permission_callback' => function () {
                    return current_user_can('manage_options');
                },
            )
        );

        register_rest_route(
            'storychief/migrate',
            'reset',
            array(
                'methods' => 'POST',
                'callback' => [Rest::class, 'reset'],
                'permission_callback' => function () {
                    return current_user_can('manage_options');
                },
            )
        );
    }

    public static function settings_link($links)
    {
        $settings_link = '<a href="'.self::get_settings_url().'">'.__('Settings').'</a>';

        array_push($links, $settings_link);

        return $links;
    }

    public static function display_configuration_page()
    {
        $uri = plugin_dir_url(STORYCHIEF_MIGRATE_DIR.'/index.php');
        $total_posts = Admin::get_total_posts();
        $total_completed = Admin::get_total_completed();
        $total_percentage = Admin::get_total_percentage();
        $completed = false;
        $post_types = self::get_available_post_types();
        $selected_post_types = self::get_selected_post_types();
        $default_post_type = self::get_default_post_type();
        $default_post_type_count = self::get_post_type_count($default_post_type);
        $custom_field_key = self::get_custom_field_key();
        $language_setup = self::get_language_setup();
        $total_failed = self::total_errors();

        wp_enqueue_style('storychief-migrate-css', $uri.'/css/main.css', null, filemtime(STORYCHIEF_MIGRATE_DIR . '/css/main.css'));
        wp_enqueue_script('storychief-migrate-js', $uri.'/js/main.js', null, filemtime(STORYCHIEF_MIGRATE_DIR . '/js/main.js'), true);

        wp_localize_script(
            'storychief-migrate-js',
            'wpStoryChiefMigrate',
            [
                'rest_api_url' => rest_url(''),
                'settings_url' => self::get_settings_url(),
                'site_url' => site_url(),
                'nonce' => wp_create_nonce('wp_rest'),
                'total_posts' => $total_posts,
                'total_completed' => $total_completed,
                'total_failed' => $total_failed,
                'total_percentage' => $total_percentage,
                'completed' => $completed,
                'selected_post_types' => $selected_post_types,
                'custom_field_key' => $custom_field_key,
            ]
        );

        require STORYCHIEF_MIGRATE_DIR.'/views/general.php';
    }

    public static function get_settings_url()
    {
        return admin_url('options-general.php?page=storychief-migrate');
    }

    public static function get_rest_url()
    {
        return defined('STORYCHIEF_REST_URI') ? STORYCHIEF_REST_URI : 'https://api.storychief.io/1.0';
    }

    public static function get_option($key, $default = null)
    {
        return get_option(self::OPTION_PREFIX.$key, $default);
    }

    public static function update_option($key, $value)
    {
        return update_option(self::OPTION_PREFIX.$key, $value);
    }

    public static function debug_mode()
    {
        if (!self::get_option('debug_mode', false)) {
            return;
        }

        if (function_exists('error_reporting')) {
            error_reporting(E_ALL);
        }

        if (function_exists('ini_set')) {
            ini_set('display_errors', '0');
            ini_set('log_errors', '1');
        }
    }

    public static function get_total_percentage()
    {
        $total_posts = Admin::get_total_posts();
        $total_completed = Admin::get_total_completed();

        if (!$total_posts) {
            return 100;
        }

        return $total_completed <= $total_posts ? ($total_completed / $total_posts * 100) : 100;
    }

    public static function get_page_url()
    {
        $args = ['page' => 'storychief-migrate'];

        return add_query_arg($args, admin_url('options-general.php'));
    }

    public static function get_total_posts()
    {
        return self::get_query(
            [
                'post_status' => ['publish', 'draft', 'pending', 'future', 'private'],
                'post_type' => self::get_selected_post_types(),
                'posts_per_page' => 1,
            ],
            'get_total_posts'
        )->found_posts;
    }

    public static function get_total_completed()
    {
        return self::get_query(
            [
                'post_status' => ['publish', 'draft', 'pending', 'future', 'private'],
                'post_type' => self::get_selected_post_types(),
                'posts_per_page' => 5,
                'meta_query' => [
                    [
                        'key' => 'storychief_migrate_complete',
                        'compare' => 'EXISTS',
                    ]
                ]
            ],
            'get_total_completed'
        )->found_posts;
    }

    public static function total_errors()
    {
        return self::get_query(
            [
                'post_status' => ['publish', 'draft', 'pending', 'future', 'private'],
                'post_type' => self::get_selected_post_types(),
                'posts_per_page' => 1,
                'meta_query' => [
                    [
                        'key' => 'storychief_migrate_error',
                        'compare' => 'EXISTS',
                    ]
                ]
            ],
            'total_errors'
        )->found_posts;
    }

    public static function get_errors()
    {
        return self::get_query(
            [
                'post_status' => ['publish', 'draft', 'pending', 'future', 'private'],
                'post_type' => self::get_selected_post_types(),
                'posts_per_page' => -1,
                'meta_query' => [
                    [
                        'key' => 'storychief_migrate_error',
                        'compare' => 'EXISTS',
                    ]
                ]
            ],
            'get_errors'
        );
    }

    public static function get_recent_errors($limit = 5)
    {
        return self::get_query(
            [
                'post_status' => ['publish', 'draft', 'pending', 'future', 'private'],
                'post_type' => self::get_selected_post_types(),
                'posts_per_page' => $limit,
                'orderby' => 'ID',
                'order' => 'DESC',
                'meta_query' => [
                    [
                        'key' => 'storychief_migrate_error',
                        'compare' => 'EXISTS',
                    ]
                ]
            ],
            'get_recent_errors'
        );
    }

    public static function reset_migration_state(array $post_types)
    {
        $query = self::get_query(
            [
                'post_status' => ['publish', 'draft', 'pending', 'future', 'private'],
                'post_type' => $post_types,
                'posts_per_page' => -1,
                'fields' => 'ids',
                'no_found_rows' => true,
            ],
            'reset_migration_state'
        );

        foreach ((array) $query->posts as $post_id) {
            delete_post_meta($post_id, 'storychief_migrate_complete');
            delete_post_meta($post_id, 'storychief_migrate_error');
        }

        wp_reset_postdata();
    }

    public static function reset_migration_status()
    {
        self::reset_migration_state(self::get_selected_post_types());
    }

    public static function get_query(array $query_args, $query_type)
    {
        $query_args = self::add_multilingual_query_args($query_args);
        $query_args = apply_filters('storychief_migrate_wp_query', $query_args, $query_type);

        if (self::should_query_all_wpml_languages($query_args)) {
            add_action('pre_get_posts', [self::class, 'switch_wpml_query_language']);
        }

        $query = new WP_Query($query_args);

        if (self::should_query_all_wpml_languages($query_args)) {
            remove_action('pre_get_posts', [self::class, 'switch_wpml_query_language']);
            do_action('wpml_switch_language', null);
        }

        return $query;
    }

    public static function switch_wpml_query_language(WP_Query $query)
    {
        if ($query->get('storychief_migrate_all_languages')) {
            do_action('wpml_switch_language', 'all');
        }
    }

    public static function get_available_post_types()
    {
        $post_types = get_post_types(
            [
                'show_ui' => true,
            ],
            'objects'
        );

        foreach (['attachment', 'revision', 'nav_menu_item', 'custom_css', 'customize_changeset', 'oembed_cache', 'user_request', 'wp_block', 'wp_template', 'wp_template_part', 'wp_navigation', 'wp_global_styles'] as $post_type) {
            unset($post_types[$post_type]);
        }

        uasort(
            $post_types,
            function ($left, $right) {
                return strcmp($left->labels->singular_name, $right->labels->singular_name);
            }
        );

        return $post_types;
    }

    public static function get_post_type_count($post_type)
    {
        return self::get_query(
            [
                'post_status' => ['publish', 'draft', 'pending', 'future', 'private'],
                'post_type' => $post_type,
                'posts_per_page' => 1,
            ],
            'get_post_type_count'
        )->found_posts;
    }

    public static function get_selected_post_types()
    {
        $selected_post_types = self::get_option(self::OPTION_POST_TYPES);

        if (!is_array($selected_post_types) || empty($selected_post_types)) {
            $selected_post_types = [self::get_default_post_type()];
        }

        $selected_post_types = self::sanitize_post_types($selected_post_types);

        if (empty($selected_post_types)) {
            return ['post'];
        }

        return $selected_post_types;
    }

    public static function get_default_post_type()
    {
        $default_post_type = sanitize_key(self::get_option('post_type', 'post'));
        $available_post_types = self::get_available_post_types();

        if (isset($available_post_types[$default_post_type])) {
            return $default_post_type;
        }

        return 'post';
    }

    public static function sanitize_post_types($post_types)
    {
        if (!is_array($post_types)) {
            $post_types = [$post_types];
        }

        $available_post_types = array_keys(self::get_available_post_types());

        $post_types = array_values(
            array_unique(
                array_filter(
                    array_map('sanitize_key', $post_types),
                    function ($post_type) use ($available_post_types) {
                        return in_array($post_type, $available_post_types, true);
                    }
                )
            )
        );

        return $post_types;
    }

    public static function get_custom_field_key()
    {
        return self::sanitize_custom_field_key(self::get_option(self::OPTION_CUSTOM_FIELD_KEY, ''));
    }

    public static function sanitize_custom_field_key($custom_field_key)
    {
        $custom_field_key = is_string($custom_field_key) ? sanitize_text_field($custom_field_key) : '';

        return trim($custom_field_key);
    }

    public static function persist_migration_settings(array $post_types, $custom_field_key)
    {
        self::update_option(self::OPTION_POST_TYPES, $post_types);
        self::update_option(self::OPTION_CUSTOM_FIELD_KEY, self::sanitize_custom_field_key($custom_field_key));
    }

    public static function get_language_setup()
    {
        if (function_exists('pll_languages_list')) {
            $languages = [];

            foreach ((array) pll_languages_list(['fields' => false, 'hide_empty' => 0]) as $language) {
                $languages[] = [
                    'code' => isset($language->slug) ? $language->slug : '',
                    'locale' => isset($language->locale) ? $language->locale : '',
                    'label' => isset($language->name) ? $language->name : '',
                ];
            }

            return [
                'source' => 'Polylang',
                'languages' => array_values(array_filter($languages)),
            ];
        }

        if (has_filter('wpml_active_languages')) {
            $languages = apply_filters(
                'wpml_active_languages',
                null,
                [
                    'skip_missing' => 0,
                    'orderby' => 'code',
                ]
            );

            if (is_array($languages)) {
                return [
                    'source' => 'WPML',
                    'languages' => array_values(
                        array_map(
                            function ($language) {
                                return [
                                    'code' => isset($language['language_code']) ? $language['language_code'] : '',
                                    'locale' => isset($language['default_locale']) ? $language['default_locale'] : '',
                                    'label' => isset($language['native_name']) ? $language['native_name'] : '',
                                ];
                            },
                            $languages
                        )
                    ),
                ];
            }
        }

        return [
            'source' => 'WordPress',
            'languages' => [
                [
                    'code' => get_locale(),
                    'locale' => get_locale(),
                    'label' => get_locale(),
                ],
            ],
        ];
    }

    public static function add_multilingual_query_args(array $query_args)
    {
        if (function_exists('pll_languages_list')) {
            $query_args['lang'] = '';
        }

        if (has_filter('wpml_current_language')) {
            $query_args['storychief_migrate_all_languages'] = true;
        }

        return $query_args;
    }

    public static function should_query_all_wpml_languages(array $query_args)
    {
        return has_filter('wpml_current_language') && !empty($query_args['storychief_migrate_all_languages']);
    }

    /**
     * Validate if the API-key works
     *
     * @param  string  $api_key
     * @return bool
     */
    public static function connection_check($api_key)
    {
        if (empty($api_key)) {
            return false;
        }

        $response = wp_remote_get(
            Admin::get_rest_url().'/me',
            [
                'timeout' => 10,
                'headers' => [
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                    'Authorization' => 'Bearer '.$api_key,
                ],
                'sslverify' => false,
            ]
        );

        if ($response instanceof WP_Error) {
            return false;
        }

        return $response['response']['code'] < 400;
    }

    /**
     * Detect if the channel exists and is configured correctly as a WordPress website.
     *
     * @param $api_key
     * @param $destination_id
     * @return bool
     */
    public static function destination_exists($api_key, $destination_id)
    {
        if (empty($destination_id)) {
            return false;
        }

        $response = wp_remote_get(
            Admin::get_rest_url().'/destinations/'.$destination_id,
            [
                'timeout' => 10,
                'headers' => [
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                    'Authorization' => 'Bearer '.$api_key,
                ],
                'sslverify' => false,
            ]
        );

        if ($response['response']['code'] >= 400) {
            return false;
        }

        $json = json_decode($response['body'], true);

        return
            isset($json['data']['id'], $json['data']['status'], $json['data']['type']) &&
            $json['data']['status'] === 'configured' &&
            $json['data']['type'] === 'wordpress';
    }
}
