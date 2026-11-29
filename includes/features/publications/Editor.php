<?php

namespace TheCore\Collectivity\Publications;

defined('ABSPATH') || exit;

final class Editor {
    const META = '_tccm_editorial_article';

    public static function register(): void {
        $url = THECORE_COLLECTIVITY_MANAGEMENT_URL . 'includes/features/publications/';
        wp_register_script('tccm-publication-editor', $url . 'editor.js', ['wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-i18n', 'wp-escape-html', 'wp-rich-text', 'wp-a11y', 'tccm-publication-component-view'], THECORE_COLLECTIVITY_MANAGEMENT_VERSION, true);
        wp_register_script('tccm-publication-workspace', $url . 'writing-workspace.js', [], THECORE_COLLECTIVITY_MANAGEMENT_VERSION, true);
        wp_register_script('tccm-publication-rich-field', $url . 'rich-field.js', ['wp-element', 'wp-autop'], THECORE_COLLECTIVITY_MANAGEMENT_VERSION, true);
        wp_register_script('tccm-publication-component-view', $url . 'component-view.js', ['wp-element', 'wp-components', 'wp-block-editor', 'wp-data', 'wp-core-data', 'tccm-publication-rich-field'], THECORE_COLLECTIVITY_MANAGEMENT_VERSION, true);
        wp_register_style('tccm-writing-canvas', $url . 'writing-canvas.css', [], THECORE_COLLECTIVITY_MANAGEMENT_VERSION);
        wp_register_script('tccm-publication-library', $url . 'library.js', [], THECORE_COLLECTIVITY_MANAGEMENT_VERSION, true);
        wp_register_style('tccm-publication', $url . 'publication.css', [], THECORE_COLLECTIVITY_MANAGEMENT_VERSION);
        register_block_type('tccm/section', [
            'api_version' => 3, 'attributes' => ['design' => ['type' => 'object'], 'values' => ['type' => ['object', 'array'], 'default' => (object) []]],
            'render_callback' => [Media::class, 'render'], 'style_handles' => ['tccm-publication'],
        ]);
    }

    public static function settings(array $settings, $context): array {
        if (empty($context->post) || !self::managed($context->post->ID)) return $settings;
        $assemble = current_user_can(Library::ASSEMBLE);
        $settings['allowedBlockTypes'] = ['tccm/section'];
        $settings['canLockBlocks'] = false;
        $settings['codeEditingEnabled'] = false;
        $settings['templateLock'] = $assemble ? false : 'all';
        $settings['enableOpenverseMediaCategory'] = false;
        return $settings;
    }

    public static function assets(): void {
        global $post;
        if (!$post || !self::managed($post->ID)) return;
        wp_enqueue_media();
        wp_enqueue_style('tccm-writing-canvas');
        if (!empty($_GET['tccm_canvas'])) {
            wp_add_inline_script('wp-edit-post', "wp.data.dispatch('core/preferences').setDefaults('core/edit-post',{welcomeGuide:false,metaBoxesMainIsOpen:false});", 'after');
        }
        if (!empty($_GET['tccm_canvas']) && current_user_can(Library::ASSEMBLE)) {
            wp_enqueue_style('tccm-publication');
            wp_enqueue_script('tccm-publication-library');
            wp_enqueue_script('tccm-publication-workspace');
        }
        wp_enqueue_script('tccm-publication-editor');
        require_once ABSPATH . WPINC . '/class-wp-editor.php';
        $locale = get_user_locale();
        $fields = [];
        foreach (Components::catalog() as $entry) $fields[$entry['component']] = Components::fields($entry['component']);
        wp_add_inline_script('tccm-publication-editor', 'window.tccmPublications=' . wp_json_encode([
            'tinymce' => includes_url('js/tinymce/tinymce.min.js'), 'mceLocale' => $locale,
            'mceStrings' => json_decode(\_WP_Editors::wp_mce_translation($locale, true), true) ?: (object) [],
            'ajax' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce('tccm_publication_preview'),
            'article' => $post->ID, 'embedded' => !empty($_GET['tccm_canvas']),
            'fields' => $fields, 'designs' => Library::designs(), 'labels' => Library::parts(), 'assemble' => current_user_can(Library::ASSEMBLE),
        ], JSON_HEX_TAG | JSON_HEX_AMP) . ';', 'before');
    }

    public static function canvas_styles(): void {
        global $post;
        if (is_admin() && $post && self::managed($post->ID)) wp_enqueue_style('tccm-writing-canvas');
    }

    public static function component_preview(): void {
        check_ajax_referer('tccm_publication_preview', 'nonce');
        $article = absint($_POST['article'] ?? 0);
        $id = absint($_POST['component'] ?? 0);
        $part = sanitize_key($_POST['part'] ?? '');
        $allowed = $id ? Components::owned($id) && get_post_status($id) === 'publish' : in_array($part, ['video', 'gallery', 'file'], true);
        if (!$allowed || !current_user_can(Library::WRITE) || !self::managed($article) || !current_user_can('edit_post', $article)) {
            wp_die('Aperçu indisponible.', '', ['response' => 403]);
        }
        $values = json_decode(wp_unslash($_POST['values'] ?? ''), true);
        if (!is_array($values)) wp_die('Contenu invalide.', '', ['response' => 400]);
        $html = $id ? Components::render($id, $values, true) : Media::render(['design' => ['parts' => [$part]], 'values' => [$values]]);
        wp_enqueue_style('tccm-publication');
        if (Components::available()) \Elementor\Plugin::$instance->frontend->enqueue_styles();
        ob_start();
        wp_print_styles();
        $styles = ob_get_clean();
        wp_send_json_success(['html' => $html, 'styles' => $styles]);
    }

    public static function managed(int $id): bool {
        return (bool) get_post_meta(wp_is_post_revision($id) ?: $id, self::META, true);
    }

    public static function excerpt($excerpt, $post): string {
        if ($excerpt !== '' || !$post || !self::managed($post->ID)) return (string) $excerpt;
        $text = [];
        foreach (parse_blocks($post->post_content) as $block) {
            foreach (($block['attrs']['design']['parts'] ?? []) as $index => $kind) {
                if ($kind !== 'text') continue;
                $value = $block['attrs']['values'][$index] ?? [];
                foreach (['heading', 'body'] as $key) {
                    $plain = wp_strip_all_tags((string) ($value[$key] ?? ''));
                    if ($plain !== '') $text[] = $plain;
                }
            }
        }
        return wp_trim_words(implode(' ', $text), (int) apply_filters('excerpt_length', 55));
    }

    private static function designs_in(string $content): ?array {
        $result = [];
        foreach (parse_blocks($content) as $block) {
            if (empty($block['blockName']) && trim($block['innerHTML']) === '') continue;
            if ($block['blockName'] !== 'tccm/section' || !is_array($block['attrs']['design'] ?? null)
                || $block['innerBlocks'] || trim($block['innerHTML']) !== '') return null;
            $result[] = $block['attrs']['design'];
        }
        return $result;
    }

    public static function valid_change(int $id, string $content): bool {
        $before = self::designs_in((string) get_post_field('post_content', $id, 'raw'));
        $after = self::designs_in($content);
        if ($before === null || $after === null) return false;
        if (!current_user_can(Library::ASSEMBLE)) return $before == $after;
        $available = array_values(Library::designs());
        foreach ($after as $design) {
            if (in_array($design, $available, false)) continue;
            // Existing retired sections may be retained or moved in this article.
            $index = array_search($design, $before, false);
            if ($index === false) return false;
            unset($before[$index]);
        }
        return true;
    }

    public static function rest_fields($response, $post, $request) {
        if ($request->get_param('context') !== 'edit' || !self::managed($post->ID) || !is_array($response->data['meta'] ?? null)) return $response;
        // Gutenberg sends the full meta object back when a post field changes.
        // Keep the Elementor fields this author cannot edit out of that object.
        foreach (array_keys($response->data['meta']) as $key) {
            if (str_starts_with($key, '_elementor_') && !current_user_can('edit_post_meta', $post->ID, $key)) {
                unset($response->data['meta'][$key]);
            }
        }
        return $response;
    }

    public static function rest_guard($prepared, $request) {
        $id = absint($request['id'] ?? 0);
        if (is_wp_error($prepared) || !$id || !self::managed($id) || !isset($prepared->post_content)) return $prepared;
        return self::valid_change($id, $prepared->post_content) ? $prepared :
            new \WP_Error('tccm_publication_layout', 'Cette modification dépasse les droits sur la composition.', ['status' => 403]);
    }

    public static function guard(array $data, array $args): array {
        $id = (int) ($args['ID'] ?? 0);
        $target = ($data['post_type'] ?? '') === 'revision' ? (int) ($data['post_parent'] ?? 0) : $id;
        if (!$target || !self::managed($target) || !isset($data['post_content'])) return $data;
        if (!self::valid_change($target, wp_unslash($data['post_content']))) {
            $data['post_content'] = wp_slash((string) get_post_field('post_content', $target, 'raw'));
        }
        return $data;
    }
}
