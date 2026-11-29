<?php

namespace TheCore\Collectivity\Publications;

defined('ABSPATH') || exit;

final class CompositionPreview {
    const PARAM = 'tccm_composition';
    const EXAMPLES = 'tccm_publication_preview_examples';

    private static function example(string $ref): ?array {
        $layout = Library::layouts()[$ref] ?? null;
        if (!$layout) return null;
        $designs = Library::designs();
        $parts = [];
        foreach ($layout['sections'] as $key) {
            if (!isset($designs[$key])) return null;
            $parts = array_merge($parts, $designs[$key]['parts']);
        }
        $kind = in_array('gallery', $parts, true) ? 'photos' : (in_array('video', $parts, true) ? 'interview' : 'brief');
        $examples = (array) get_option(self::EXAMPLES, []);
        $settings = (array) ($examples[$ref] ?? $examples[$kind] ?? []);
        $source = !empty($settings['post']) ? get_post(absint($settings['post'])) : null;
        if (!$source || $source->post_type !== 'post' || $source->post_status !== 'publish' || $source->post_password !== '') {
            $source = get_posts(['numberposts' => 1, 'post_type' => 'post', 'post_status' => 'publish', 'has_password' => false])[0] ?? null;
            if (!$source) return null;
            $settings = [];
        }
        $cover = (int) get_post_thumbnail_id($source);
        $photos = $settings['photos'] ?? [];
        if (!$photos && $kind === 'photos') {
            $photos = get_posts(['post_type' => 'attachment', 'post_mime_type' => 'image', 'post_status' => 'inherit',
                'post_parent' => $source->ID, 'numberposts' => 6, 'fields' => 'ids', 'orderby' => 'menu_order ID', 'order' => 'ASC']);
        }
        $photos = array_values(array_unique(array_filter(array_map('absint', (array) $photos), 'wp_attachment_is_image')));
        return compact('source', 'cover', 'photos', 'kind', 'settings', 'layout', 'designs');
    }

    public static function card(string $ref): string {
        $example = self::example($ref);
        if (!$example) return '<p>Aperçu indisponible.</p>';
        $url = add_query_arg(self::PARAM, $ref, home_url('/'));
        $miniature = add_query_arg('tccm_miniature', '1', $url);
        $label = sprintf('Agrandir l’aperçu de « %s » (nouvel onglet)', $example['layout']['name']);
        return '<div class="tccm-page-preview"><div class="tccm-page-sheet" aria-hidden="true" inert>'
            . '<iframe tabindex="-1" loading="lazy" sandbox="allow-same-origin" title="' . esc_attr($label)
            . '" src="' . esc_url($miniature) . '"></iframe></div>'
            . '<a class="tccm-page-open" href="' . esc_url($url) . '" target="_blank" rel="noopener" aria-label="' . esc_attr($label)
            . '">Agrandir l’aperçu <span aria-hidden="true">↗</span></a></div>';
    }

    private static function paragraphs(array $example): array {
        if (!empty($example['settings']['paragraphs'])) {
            return array_map(static function ($paragraph) {
                $text = is_array($paragraph)
                    ? wp_kses((string) ($paragraph['html'] ?? ''), ['strong' => [], 'em' => [], 'a' => ['href' => true]])
                    : esc_html($paragraph);
                return '<p>' . $text . '</p>';
            }, $example['settings']['paragraphs']);
        }
        $source = $example['source'];
        $paragraphs = [];
        foreach (parse_blocks($source->post_content) as $block) {
            if ($block['blockName'] === 'core/paragraph' && trim(wp_strip_all_tags($block['innerHTML'])) !== '') {
                $paragraphs[] = Media::rich_text($block['innerHTML']);
            }
        }
        if (!$paragraphs && $source->post_excerpt !== '') $paragraphs[] = '<p>' . esc_html(wp_strip_all_tags($source->post_excerpt)) . '</p>';
        if (!$paragraphs) $paragraphs[] = '<p>' . esc_html(wp_trim_words(wp_strip_all_tags(strip_shortcodes($source->post_content)), 65)) . '</p>';
        return $paragraphs;
    }

    private static function content(array $example): string {
        $paragraphs = self::paragraphs($example);
        $heading = sanitize_text_field($example['settings']['heading'] ?? '');
        $blocks = [];
        $source = $example['source'];
        $text_fields = 0;
        foreach ($example['layout']['sections'] as $key) {
            $text_fields += count(array_keys($example['designs'][$key]['parts'], 'text', true));
        }
        $video = $example['settings']['video'] ?? '';
        if (!$video && preg_match('~https://(?:www\.)?(?:youtube\.com/watch\?v=|youtu\.be/)[A-Za-z0-9_-]+~', $source->post_content, $match)) $video = $match[0];
        foreach ($example['layout']['sections'] as $key) {
            $design = $example['designs'][$key];
            $block = Library::block($design);
            foreach ($design['parts'] as $index => $part) {
                $value = [];
                if ($part === 'text') {
                    $count = (int) ceil(count($paragraphs) / max(1, $text_fields--));
                    $value = ['heading' => $heading, 'body' => implode("\n", array_splice($paragraphs, 0, $count))];
                    $heading = '';
                } elseif ($part === 'gallery') {
                    $value['images'] = array_map(static fn($id) => ['id' => $id], $example['photos'] ?: array_filter([$example['cover']]));
                } elseif ($part === 'image') {
                    $value['id'] = $example['cover'];
                } elseif ($part === 'video' && $video) {
                    $value = ['url' => $video, 'poster' => ['id' => $example['cover']]];
                } elseif ($part === 'file' && !empty($example['settings']['file'])) {
                    $value['id'] = absint($example['settings']['file']);
                }
                $block['attrs']['values'][$index] = $value;
            }
            $blocks[] = $block;
        }
        return serialize_blocks($blocks);
    }

    public static function request(array $vars): array {
        if (is_admin() || !isset($_GET[self::PARAM])) return $vars;
        if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);
        nocache_headers();
        header('X-Robots-Tag: noindex, nofollow');
        if (!current_user_can(Library::WRITE)) wp_die('Connectez-vous à votre espace de rédaction pour ouvrir cet aperçu.', '', ['response' => 403]);
        $ref = is_string($_GET[self::PARAM]) ? sanitize_key(wp_unslash($_GET[self::PARAM])) : '';
        $example = self::example($ref);
        if (!$example) wp_die('Cette composition est indisponible.', '', ['response' => 404]);
        $id = (int) $example['source']->ID;
        $blocks = self::content($example);
        if (($_GET['tccm_miniature'] ?? '') === '1') {
            header("Content-Security-Policy: script-src 'none'; frame-src 'none'; object-src 'none'; frame-ancestors 'self'; form-action 'none'");
            remove_action('wp_head', 'wp_print_head_scripts', 9);
            remove_action('wp_footer', 'wp_print_footer_scripts', 20);
            add_filter('wp_lazy_loading_enabled', '__return_false');
            add_action('wp_head', static function () {
                echo '<meta name="tccm-page-sheet" content="1"><style>'
                    . 'html,body{height:auto!important;min-height:0!important;scroll-behavior:auto!important}'
                    . 'html{overflow:hidden!important} .elementor-invisible{visibility:visible!important}'
                    . '.thecore-cc,#wpadminbar{display:none!important}</style>';
            }, 100);
        }
        add_filter('redirect_canonical', '__return_false');
        add_filter('show_admin_bar', '__return_false');
        add_filter('wp_robots', 'wp_robots_sensitive_page');
        // Use the normal single-post template even when the source was built as a standalone Elementor page.
        add_filter('get_post_metadata', static function ($value, $post_id, $key, $single) use ($id) {
            if ((int) $post_id !== $id) return $value;
            if ($key === '_elementor_edit_mode') return $single ? '' : [];
            if ($key === '_wp_page_template') return $single ? 'default' : ['default'];
            return $value;
        }, 10, 4);
        add_filter('the_content', static function ($content) use ($id, $blocks) {
            return get_the_ID() === $id && $content === get_the_content(null, false, $id) ? $blocks : $content;
        }, 1);
        add_action('wp_enqueue_scripts', static function () use ($example) {
            wp_enqueue_style('tccm-publication');
            foreach ($example['layout']['sections'] as $key) {
                $design = $example['designs'][$key];
                if (!empty($design['component'])) Components::styles($design['component']);
                if (in_array('gallery', $design['parts'], true)) wp_enqueue_style('thecore-gallery');
            }
        }, 50);
        return ['p' => $id, 'post_type' => 'post'];
    }
}
