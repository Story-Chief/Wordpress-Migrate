<?php

namespace StoryChiefMigrate;

use WP_Error;
use WP_Query;
use WP_REST_Controller;
use WP_REST_Request;
use WP_Term;
use WP_User;
use WP_User_Query;

class Rest extends WP_REST_Controller
{
    public static function reset(WP_REST_Request $request)
    {
        Admin::debug_mode();
        Admin::reset_migration_status();

        return [
            'data' => [
                'total_posts' => Admin::get_total_posts(),
                'total_completed' => Admin::get_total_completed(),
                'total_failed' => Admin::total_errors(),
                'total_percentage' => Admin::get_total_percentage(),
                'completed' => false,
            ],
        ];
    }

    public static function connection_check(WP_REST_Request $request)
    {
        Admin::debug_mode();

        $params = $request->get_json_params();

        return [
            'data' => [
                'success' => Admin::connection_check(isset($params['api_key']) ? $params['api_key'] : null),
            ],
        ];
    }

    /**
     * This route returns every WordPress destination inside StoryChief
     *
     * @param  WP_REST_Request  $request
     * @return WP_Error|array
     */
    public static function destinations(WP_REST_Request $request)
    {
        Admin::debug_mode();

        $params = $request->get_json_params();
        $api_key = isset($params['api_key']) ? $params['api_key'] : null;

        if (!Admin::connection_check($api_key)) {
            return new WP_Error(
                'invalid_api_key',
                "Sorry, your API-key is incorrect",
                ['status' => 403]
            );
        }

        $response = wp_remote_get(
            Admin::get_rest_url().'/destinations?destination_type=wordpress',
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

        $data = array_filter(
            json_decode($response['body'], true)['data'],
            function (array $destination) {
                return $destination['status'] === 'configured';
            }
        );

        $data = array_map(
            function (array $destination) {
                $url = isset($destination['url']) ? $destination['url'] : null;
                $url = $url ?: (isset($destination['website_url']) ? $destination['website_url'] : null);
                $url = $url ?: (isset($destination['site_url']) ? $destination['site_url'] : null);
                $url = $url ?: (isset($destination['domain']) ? $destination['domain'] : null);

                return [
                    'id' => $destination['id'],
                    'name' => $destination['name'],
                    'url' => $url,
                ];
            },
            $data
        );

        return [
            'data' => $data,
        ];
    }

    /**
     * @param  WP_REST_Request  $request
     * @return array[]|WP_Error
     */
    public static function run(WP_REST_Request $request)
    {
        Admin::debug_mode();

        $params = $request->get_json_params();
        $api_key = isset($params['api_key']) ? $params['api_key'] : null;
        $destination_id = isset($params['destination_id']) ? $params['destination_id'] : null;
        $post_types = Admin::sanitize_post_types(isset($params['post_types']) ? $params['post_types'] : []);
        $custom_field_key = Admin::sanitize_custom_field_key(isset($params['custom_field_key']) ? $params['custom_field_key'] : '');
        $language_mode = isset($params['language_mode']) ? sanitize_key($params['language_mode']) : 'detect';
        $language = isset($params['language']) ? sanitize_key($params['language']) : '';
        $retry_failed_only = !empty($params['retry_failed_only']);
        $reset_all = !empty($params['reset_all']);

        if (!Admin::connection_check($api_key)) {
            return new WP_Error(
                'invalid_api_key',
                "Sorry, your API-key is incorrect.",
                ['status' => 403]
            );
        }

        if (!Admin::destination_exists($api_key, $destination_id)) {
            return new WP_Error(
                'invalid_api_key',
                "Sorry, that channel does not exist.",
                ['status' => 403]
            );
        }

        if (empty($post_types)) {
            return new WP_Error(
                'invalid_post_types',
                "Sorry, please select at least one post type.",
                ['status' => 400]
            );
        }

        Admin::persist_migration_settings($post_types, $custom_field_key);

        if ($reset_all && !$retry_failed_only) {
            Admin::reset_migration_state($post_types);
        }

        // Mapping of keys between WordPress and StoryChief
        $authors = self::get_authors($api_key);
        $categories = self::get_terms($api_key, 'categories');
        $tags = self::get_terms($api_key, 'tags');

        $the_user_query = new WP_User_Query(
            [
                'role' => ['administrator'],
            ]
        );
        $administrators = $the_user_query->get_results();

        if (!is_array($authors)) {
            $authors = [];
        }

        $the_query = Admin::get_query(
            [
                'post_status' => ['publish', 'draft', 'pending', 'future', 'private'],
                'post_type' => $post_types,
                'posts_per_page' => $retry_failed_only ? -1 : 10,
                'orderby' => 'ID',
                'order' => 'ASC',
                'meta_query' => $retry_failed_only
                    ? [
                        [
                            'key' => 'storychief_migrate_error',
                            'compare' => 'EXISTS',
                        ]
                    ]
                    : [
                        [
                            'key' => 'storychief_migrate_complete',
                            'compare' => 'NOT EXISTS',
                        ]
                    ]
            ],
            'run'
        );

        while ($the_query->have_posts()) {
            $the_query->the_post();

            $post = get_post(get_the_ID());

            if (get_post_meta($post->ID, 'storychief_migrate_complete', true) == true) {
                if (!$retry_failed_only) {
                    continue;
                }
            }

            if ($retry_failed_only) {
                delete_post_meta($post->ID, 'storychief_migrate_error');
            }

            if (get_post_meta($post->ID, 'storychief_migrate_complete', true) == true && !$retry_failed_only) {
                continue;
            }

            $post_user = get_userdata($post->post_author);
            $post_categories = [];
            $post_tags = [];
            $post_published_at = date("Y-m-d\\TH:i:s+00:00", strtotime($post->post_date_gmt)); // W3C timestamp
            $post_author_id = null;
            $post_content = get_the_content(null, false, $post->ID);
            $post_content = apply_filters('the_content', str_replace(']]>', ']]&gt;', $post_content));
            $post_content = preg_replace('@<(script|style)[^>]*?>.*?</\\1>@si', '', $post_content);

            if (!$post_user) {
                // Edge case:
                // Some posts may not have an author, this can be because the original user got deleted
                $post_user = $administrators[0];
            }

            if (isset($authors[$post_user->user_email])) {
                $post_author_id = $authors[$post_user->user_email];
            } else {
                $post_author_id = $authors[$post_user->user_email] = self::create_author($api_key, $post_user);
            }

            foreach (wp_get_post_categories($post->ID) as $category_id) {
                /** @var WP_Term $category */
                $category = get_category($category_id);

                if (isset($categories[$category->slug])) {
                    $post_categories[] = $categories[$category->slug];
                } else {
                    // Create category through the API
                    $sc_category_id = self::create_term($api_key, $category, 'categories');

                    $categories[$category->slug] = $sc_category_id;
                    $post_categories[] = $sc_category_id;
                }
            }

            foreach (wp_get_post_tags($post->ID) as $tag_id) {
                /** @var WP_Term $tag */
                $tag = get_category($tag_id);

                if (isset($tags[$tag->slug])) {
                    $post_tags[] = $tags[$tag->slug];
                } else {
                    // Create tag through the API
                    $sc_tag_id = self::create_term($api_key, $tag, 'tags');

                    $tags[$tag->slug] = $sc_tag_id;
                    $post_tags[] = $sc_tag_id;
                }
            }

            // Apply hook:
            // Developers can use this hook, to add extra parameters such as language, source_id, ...
            // Read more: https://developers.storychief.io/

            $excerpt = !empty($post->post_excerpt) ? $post->post_excerpt : null;
            $post_language = self::get_post_language($post, $language_mode, $language);

            $post_body = [
                'title' => get_the_title($post->ID),
                'content' => $post_content,
                'slug' => $post->post_name,
                'custom_fields' => [],
                'seo_title' => get_the_title($post->ID),
                'seo_description' => $excerpt,
                'categories' => $post_categories,
                'tags' => $post_tags,
                'author_id' => $post_author_id,
                'language' => $post_language,
            ];

            if (!empty($custom_field_key)) {
                $post_body['custom_fields'][$custom_field_key] = $post->post_type;
            }

            if (has_post_thumbnail()) {
                $image = wp_get_attachment_image_src(get_post_thumbnail_id($post->ID), 'large');

                if ($image && isset($image[0])) {
                    $image_url = str_replace(basename($image[0]), '', $image[0]) . rawurlencode(basename($image[0]));
                    // Replace white space with %20, or else URL validation fails
                    $post_body['featured_image'] = $image_url;
                    $post_body['featured_image_alt'] = get_post_meta(
                        get_post_thumbnail_id(),
                        '_wp_attachment_image_alt',
                        true
                    );
                }
            }

            $body = apply_filters(
                'storychief_migrate_alter_body',
                $post_body,
                $post
            );

            $response = wp_remote_post(
                Admin::get_rest_url().'/stories',
                [
                    'timeout' => 30,
                    'headers' => [
                        'Content-Type' => 'application/json',
                        'Accept' => 'application/json',
                        'Authorization' => 'Bearer '.$api_key,
                    ],
                    'sslverify' => false,
                    'body' => json_encode($body),
                ]
            );

            if ($response instanceof WP_Error) {
                /** @var WP_Error $response */
                update_post_meta(
                    $post->ID,
                    'storychief_migrate_error',
                    [
                        'code' => 500,
                        'message' => $response->get_error_message(),
                        'type' => 'curl',
                        'errors' => $response->errors,
                    ]
                );
                update_post_meta($post->ID, 'storychief_migrate_complete', 1);
                continue;
            }

            $data = json_decode($response['body'], true);
            $code = (int)floor(round($response['response']['code']) / 100) * 100;

            if ($response['response']['code'] >= 400) {
                if ($code === 400) {
                    update_post_meta(
                        $post->ID,
                        'storychief_migrate_error',
                        [
                            'code' => $response['response']['code'],
                            'message' => isset($data['message']) ? $data['message'] : $response['response']['message'],
                            'type' => 'invalid_request',
                            'errors' => isset($data['errors']) ? $data['errors'] : [],
                        ]
                    );
                    update_post_meta($post->ID, 'storychief_migrate_complete', 1);
                    continue;
                }

                if ($code === 500) {
                    update_post_meta(
                        $post->ID,
                        'storychief_migrate_error',
                        [
                            'code' => $response['response']['code'],
                            'message' => $response['response']['message'],
                            'type' => 'internal_server_error',
                            'errors' => [],
                        ]
                    );
                    update_post_meta($post->ID, 'storychief_migrate_complete', 1);
                    continue;
                }
            }

            delete_post_meta($post->ID, 'storychief_migrate_error');
            update_post_meta($post->ID, 'storychief_migrate_complete', 1);

            // Set the story in SC as published
            wp_remote_post(
                Admin::get_rest_url().'/stories/'.$data['data']['id'].'/destinations',
                [
                    'method' => 'PUT',
                    'timeout' => 10,
                    'headers' => [
                        'Content-Type' => 'application/json',
                        'Accept' => 'application/json',
                        'Authorization' => 'Bearer '.$api_key,
                    ],
                    'sslverify' => false,
                    'body' => json_encode(
                        [
                            'published_at' => $post_published_at,
                            'external_id' => $post->ID,
                            'destination_id' => $destination_id,
                            'external_url' => get_post_permalink($post->ID),
                        ]
                    ),
                ]
            );
        }

        wp_reset_postdata();

        $total_posts = Admin::get_total_posts();
        $total_completed = Admin::get_total_completed();
        $total_failed = Admin::total_errors();
        $total_percentage = Admin::get_total_percentage();

        $completed = $retry_failed_only ? true : $total_completed >= $total_posts;

        return [
            'data' => [
                'total_posts' => $total_posts,
                'total_completed' => $total_completed,
                'total_percentage' => $total_percentage,
                'total_failed' => $total_failed,
                'completed' => $completed,
                'recent_errors' => self::get_recent_errors_payload(),
                'retry_failed_only' => $retry_failed_only,
                'reset_all' => false,
            ],
        ];
    }

    protected static function get_recent_errors_payload($limit = 5)
    {
        $errors = Admin::get_recent_errors($limit);
        $payload = [];

        while ($errors->have_posts()) {
            $errors->the_post();

            $post_id = get_the_ID();
            $post_error = get_post_meta($post_id, 'storychief_migrate_error', true);

            $payload[] = [
                'id' => $post_id,
                'title' => get_the_title($post_id),
                'edit_url' => get_edit_post_link($post_id, ''),
                'code' => isset($post_error['code']) ? $post_error['code'] : '',
                'type' => isset($post_error['type']) ? $post_error['type'] : '',
                'message' => isset($post_error['message']) ? $post_error['message'] : '',
            ];
        }

        wp_reset_postdata();

        return $payload;
    }

    protected static function get_post_language($post, $language_mode = 'detect', $language = '')
    {
        if ($language_mode === 'manual' && !empty($language)) {
            return $language;
        }

        if ($language_mode === 'default') {
            return self::locale_to_language_code(get_locale());
        }

        if (function_exists('pll_get_post_language')) {
            $language_code = pll_get_post_language($post->ID, 'slug');

            if (!empty($language_code)) {
                return $language_code;
            }
        }

        if (has_filter('wpml_post_language_details')) {
            $language_details = apply_filters('wpml_post_language_details', null, $post->ID);

            if (is_array($language_details) && !empty($language_details['language_code'])) {
                return $language_details['language_code'];
            }
        }

        return self::locale_to_language_code(get_locale());
    }

    protected static function locale_to_language_code($locale)
    {
        $locale = is_string($locale) ? $locale : '';
        $parts = preg_split('/[_-]/', $locale);

        return !empty($parts[0]) ? strtolower($parts[0]) : 'en';
    }

    protected static function get_authors($api_key)
    {
        $authors = [];
        $response = wp_remote_get(
            Admin::get_rest_url().'/authors?count=100',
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

        $json = json_decode($response['body'], true);

        foreach ($json['data'] as $author) {
            $authors[$author['email']] = $author['id'];
        }

        return $authors;
    }

    protected static function get_terms($api_key, $type)
    {
        $data = [];
        $api_url = Admin::get_rest_url().'/'.$type.'?count=100&page=1';

        while($api_url) {
            $response = wp_remote_get(
                $api_url,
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
    
            $json = json_decode($response['body'], true);
    
            foreach ($json['data'] as $row) {
                $data[$row['slug']] = $row['id'];
            }

            if (isset($json['meta']['pagination']['links']['next'])) {
                // Do this when StoryChief contains more than 100 categories / tags
                $api_url = $json['meta']['pagination']['links']['next'];
            } else {
                break;
            }
        }

        return $data;
    }

    protected static function create_author($api_key, WP_User $user)
    {
        $author = [
            'email' => $user->user_email,
            'profile_picture' => get_avatar_url(
                $user->ID,
                [
                    'size' => 200,
                ]
            ),
        ];

        $firstname = get_user_meta($user->ID, 'first_name', true);
        $lastname = get_user_meta($user->ID, 'last_name', true);
        $bio = get_user_meta($user->ID, 'description', true);

        $author['firstname'] = !empty($firstname) ? $firstname : '-';

        if (!empty($lastname)) {
            $author['lastname'] = $lastname;
        }

        if (!empty($bio)) {
            $author['bio'] = $bio;
        }

        // The hook allows to add a Twitter, Facebook link
        $body = apply_filters('storychief_migrate_alter_create_author', $author, $user);

        $response = wp_remote_post(
            Admin::get_rest_url().'/authors',
            [
                'timeout' => 10,
                'headers' => [
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                    'Authorization' => 'Bearer '.$api_key,
                ],
                'sslverify' => false,
                'body' => json_encode($body),
            ]
        );

        $json = json_decode($response['body'], true);

        return $json['data']['id'];
    }

    /**
     * @param  string  $api_key
     * @param  WP_Term  $term
     * @param  string  $type  'categories' or 'tags'
     * @return int
     */
    protected static function create_term($api_key, WP_Term $term, $type)
    {
        $response = wp_remote_post(
            Admin::get_rest_url().'/'.$type,
            [
                'timeout' => 10,
                'headers' => [
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                    'Authorization' => 'Bearer '.$api_key,
                ],
                'sslverify' => false,
                'body' => json_encode(
                    [
                        'name' => $term->name,
                        'slug' => $term->slug,
                    ]
                ),
            ]
        );

        $json = json_decode($response['body'], true);

        return $json['data']['id'];
    }
}
