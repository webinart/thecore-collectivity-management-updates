<?php

namespace TheCore\Collectivity\Publications;

use TheCore\Modules\Administration\Workspace;

defined('ABSPATH') || exit;

final class Screen {
    public static function menu(): void {
        $hook = add_submenu_page('edit.php', 'Publications', 'Publications', Library::WRITE, 'tccm-publications', [self::class, 'render']);
        if ($hook) add_action('load-' . $hook, [self::class, 'route_chooser']);
    }

    private static function workspace_url(): string {
        if (!class_exists(Workspace::class)) return '';
        $key = apply_filters('tccm_publication_screen', 'publications');
        return isset(Workspace::available_screens()[$key]) ? Workspace::url($key) : '';
    }

    public static function url(array $params = []): string {
        return add_query_arg($params, self::workspace_url() ?: admin_url('edit.php?page=tccm-publications'));
    }

    public static function route_chooser(): void {
        if (($_GET['section'] ?? '') !== 'rediger' || !in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true)) return;
        if (!current_user_can(Library::MANAGE)) return;
        $workspace = self::workspace_url();
        if ($workspace !== '') {
            wp_safe_redirect(add_query_arg('section', 'rediger', $workspace));
            exit;
        }
    }

    public static function start(): void {
        self::authorize('tccm_publication_start', Library::WRITE);
        $id = Library::create_draft(sanitize_key(wp_unslash($_POST['layout'] ?? '')));
        if (is_wp_error($id)) wp_die(esc_html($id->get_error_message()), '', ['response' => 400]);
        wp_safe_redirect(self::url(['section' => 'article', 'article' => $id]), 303);
        exit;
    }

    private static function can_use_elementor(): bool {
        return current_user_can(Library::MANAGE) && class_exists(\Elementor\User::class)
            && \Elementor\User::is_current_user_can_edit_post_type('post');
    }

    public static function visual(): void {
        self::authorize('tccm_publication_visual', Library::MANAGE);
        if (!self::can_use_elementor()) wp_die('Éditeur indisponible.', '', ['response' => 403]);
        $document = \Elementor\Plugin::$instance->documents->create('wp-post', [
            'post_type' => 'post',
            'post_status' => 'draft',
            'post_title' => 'Nouvelle actualité',
        ]);
        if (is_wp_error($document)) {
            wp_die(esc_html($document->get_error_message()), '', ['response' => 500]);
        }
        wp_safe_redirect($document->get_edit_url(), 303);
        exit;
    }

    private static function authorize(string $action, string $cap): void {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !current_user_can($cap)) wp_die('Accès refusé.', '', ['response' => 403]);
        check_admin_referer($action);
    }

    private static function form(string $action): void {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="' . esc_attr($action) . '">';
        wp_nonce_field($action);
    }

    private static function action_link(string $label, array $params, bool $primary = false): void {
        $class = $primary ? 'tccm-action tccm-primary' : 'tccm-action';
        echo '<a class="' . $class . '" href="' . esc_url(self::url($params)) . '">' . esc_html($label) . '</a>';
    }

    public static function render(): void {
        if (!current_user_can(Library::WRITE)) wp_die('Accès refusé.', '', ['response' => 403]);
        wp_enqueue_style('tccm-publication');
        $section = sanitize_key($_GET['section'] ?? '');
        if (Events::available() && in_array($section, ['agenda', 'nouvel-evenement', 'evenement'], true)) {
            Events::render_workspace();
            return;
        }
        if ($section === 'article') {
            self::article(absint($_GET['article'] ?? 0));
            return;
        }
        $library = $section === 'bibliotheque' && current_user_can(Library::MANAGE);
        $choose = $section === 'rediger';
        echo '<div class="wrap tccm-publications tccm-editorial">';
        if ($library || $choose) {
            echo '<a class="tccm-back" href="' . esc_url(self::url()) . '">← Actualités</a>';
        }
        $title = $library ? 'Bibliothèque éditoriale' : ($choose ? 'Rédiger une actualité' : 'Actualités');
        echo '<header class="tccm-editorial-head"><h1>' . esc_html($title) . '</h1>';
        if (!$library && !$choose) self::action_link('Rédiger une actualité', ['section' => 'rediger'], true);
        echo '</header>';
        if ($library || $choose) wp_enqueue_script('tccm-publication-library');
        if ($library) {
            self::library_screen();
        } elseif ($choose) {
            echo '<section class="tccm-catalog"><h2>Choisir une composition</h2><div class="tccm-catalog-grid">';
            foreach (Library::layouts() as $id => $layout) {
                echo '<article class="tccm-catalog-card tccm-composition-choice"><h3>' . esc_html($layout['name']) . '</h3>';
                self::form('tccm_publication_start');
                echo self::thumb($id, true);
                echo '<input type="hidden" name="layout" value="' . esc_attr($id) . '"><button class="tccm-action" type="submit" aria-label="' . esc_attr('Utiliser la composition ' . $layout['name']) . '">Utiliser cette composition</button></form></article>';
            }
            echo '</div></section>';
            if (self::can_use_elementor()) {
                echo '<div class="tccm-writing-alternative">';
                self::form('tccm_publication_visual');
                echo '<button class="tccm-action" type="submit">Rédiger cette actualité avec Elementor</button></form></div>';
            }
        } else {
            self::articles();
        }
        echo '</div>';
    }

    public static function article(int $id): void {
        if (!$id || get_post_type($id) !== 'post' || !Editor::managed($id) || !current_user_can('edit_post', $id)) {
            wp_die('Cet article est indisponible.', '', ['response' => 403]);
        }
        $editor = add_query_arg(['post' => $id, 'action' => 'edit', 'tccm_canvas' => 1], admin_url('post.php'));
        $event = Events::available() && Events::record($id);
        echo '<div class="tccm-editorial tccm-writing"><a class="tccm-back" href="' . esc_url($event ? Events::url($id) : self::url()) . '">' . ($event ? '← Fiche de l’événement' : '← Actualités') . '</a>';
        echo '<header class="tccm-editorial-head"><h1>' . ($event ? 'Rédiger l’événement' : 'Rédiger une actualité') . '</h1></header>';
        echo '<div class="tccm-writing-desk">';
        echo '<div class="tccm-writing-sheet"><iframe data-writing-editor src="' . esc_url($editor) . '" title="Éditeur de l’article"></iframe></div>';
        echo '</div></div>';
    }

    public static function writing_palette(): void {
        if (empty($_GET['tccm_canvas']) || !Editor::managed(absint($_GET['post'] ?? 0))) return;
        if (current_user_can(Library::ASSEMBLE)) {
            echo '<aside hidden class="tccm-writing-palette" aria-label="Sections disponibles"><h2>Sections</h2>';
            echo '<p>Glissez une section dans l’article ou cliquez pour l’ajouter.</p><div class="tccm-writing-cards">';
            foreach (Library::designs() as $key => $design) {
                echo '<button type="button" draggable="true" disabled data-section="' . esc_attr($key) . '" aria-label="' . esc_attr('Ajouter ' . $design['name']) . '">';
                echo self::thumb($key) . '<span>' . esc_html($design['name']) . '</span></button>';
            }
            echo '</div><p class="screen-reader-text" data-writing-status role="status"></p></aside>';
        }
    }

    private static function articles(): void {
        $filters = ['all' => 'Toutes', 'draft' => 'Brouillons', 'pending' => 'À valider', 'publish' => 'Publiées', 'future' => 'Programmées'];
        $status = sanitize_key($_GET['news_status'] ?? '');
        if (!isset($filters[$status])) $status = 'all';
        $page = max(1, absint($_GET['news_page'] ?? 1));
        $args = ['post_type' => 'post', 'posts_per_page' => 20, 'paged' => $page, 'orderby' => 'modified', 'order' => 'DESC',
            'ignore_sticky_posts' => true, 'suppress_filters' => true,
            'post_status' => $status === 'all' ? ['draft', 'pending', 'publish', 'future'] : [$status]];
        if (Events::available()) {
            $args['meta_query'] = [
                'relation' => 'AND',
                ['key' => Events::INTENT, 'compare' => 'NOT EXISTS'],
                ['relation' => 'OR', ['key' => \TheCore_Collectivity_Event_Agenda::META_ENABLED, 'compare' => 'NOT EXISTS'],
                    ['key' => \TheCore_Collectivity_Event_Agenda::META_ENABLED, 'value' => '1', 'compare' => '!=']],
                ['key' => '_svj_event_record', 'compare' => 'NOT EXISTS'],
            ];
        }
        if (!current_user_can('edit_others_posts')) $args['author'] = get_current_user_id();
        $articles = new \WP_Query(apply_filters('tccm_publication_list_args', $args));
        echo '<div class="tccm-list-toolbar">';
        Listings::filters($filters, $status, static fn($key) => self::url($key === 'all' ? [] : ['news_status' => $key]), 'Filtrer les actualités');
        $library = current_user_can(Library::MANAGE);
        $agenda = Events::available() && !Events::has_workspace_screen();
        if ($library || $agenda) {
            echo '<div class="tccm-editorial-tools">';
            if ($library) self::action_link('Bibliothèque éditoriale', ['section' => 'bibliotheque']);
            if ($agenda) echo '<a class="tccm-action" href="' . esc_url(Events::url()) . '">Agenda</a>';
            echo '</div>';
        }
        echo '</div>';
        echo '<section class="tccm-news" aria-label="Liste des actualités">';
        $shown = 0;
        foreach ($articles->posts as $post) {
            if (!current_user_can('edit_post', $post->ID)) continue;
            $shown++;
            $label = $post->post_status === 'pending' ? 'À valider' : get_post_status_object($post->post_status)->label;
            $edit_url = Editor::managed($post->ID) ? self::url(['section' => 'article', 'article' => $post->ID]) : get_edit_post_link($post->ID, 'raw');
            Listings::row($post, (string) $edit_url, $label, $post->post_status,
                'Modifié le ' . get_post_modified_time('j M Y', false, $post, true), (string) get_post_modified_time('c', false, $post));
        }
        if (!$shown) echo '<p>Aucun article à afficher.</p>';
        echo '</section>';
        Listings::pagination($articles, $page, static fn($number) => self::url(['news_page' => $number, 'news_status' => $status]));
    }

    public static function create_component(): void {
        self::authorize('tccm_component_create', Library::MANAGE);
        $id = Components::create(sanitize_text_field(wp_unslash($_POST['title'] ?? '')));
        if (is_wp_error($id)) wp_die(esc_html($id->get_error_message()), '', ['response' => 400, 'back_link' => true]);
        wp_safe_redirect(\Elementor\Plugin::$instance->documents->get($id)->get_edit_url(), 303);
        exit;
    }

    private static function thumb(string $ref, bool $layout = false): string {
        if ($layout) return CompositionPreview::card($ref);
        $url = add_query_arg(['action' => 'tccm_component_thumbnail', 'ref' => $ref], admin_url('admin-post.php'));
        return '<span class="tccm-catalog-thumb" aria-hidden="true" inert><iframe tabindex="-1" loading="lazy" sandbox="allow-same-origin" src="' . esc_url($url) . '" title="Aperçu"></iframe></span>';
    }

    public static function thumbnail(): void {
        if (!current_user_can(Library::WRITE)) wp_die('Accès refusé.', '', ['response' => 403]);
        $designs = Library::designs();
        if (current_user_can(Library::MANAGE)) $designs += Components::catalog(true);
        $ref = sanitize_key($_GET['ref'] ?? '');
        if (!empty($_GET['layout'])) {
            wp_safe_redirect(add_query_arg(CompositionPreview::PARAM, $ref, home_url('/')));
            exit;
        }
        $sections = [$ref];
        $html = '';
        foreach ($sections as $key) {
            if (!isset($designs[$key])) continue;
            $entry = $designs[$key];
            if (isset($entry['component'])) {
                $html .= Components::render($entry['component'], [], true);
                continue;
            }
            $html .= '<div class="sample ' . esc_attr($entry['layout']) . '">';
            foreach ($entry['parts'] as $part) {
                if ($part === 'text') {
                    $html .= '<div><h2>Au fil de la commune</h2><p>Retrouvez les nouvelles de la vie locale et les rendez-vous de la semaine.</p></div>';
                } elseif ($part === 'file') {
                    $html .= '<div class="file">↓ &nbsp; Télécharger le document</div>';
                } elseif ($part === 'video') {
                    $html .= '<div class="video">▶</div>';
                } else {
                    $count = $part === 'gallery' ? 3 : 1;
                    $html .= '<div class="photos">';
                    $images = get_posts(['post_type' => 'post', 'post_status' => 'publish', 'has_password' => false, 'meta_key' => '_thumbnail_id', 'posts_per_page' => $count]);
                    foreach ($images as $photo) $html .= get_the_post_thumbnail($photo->ID, 'medium', ['alt' => '']);
                    $html .= '</div>';
                }
            }
            $html .= '</div>';
        }
        nocache_headers();
        header('X-Robots-Tag: noindex');
        header("Content-Security-Policy: script-src 'none'; frame-src 'none'; frame-ancestors 'self'; form-action 'none'");
        header('Content-Type: text/html; charset=' . get_option('blog_charset'));
        echo '<!doctype html><html lang="fr"><head><meta charset="utf-8">';
        if (Components::available()) \Elementor\Plugin::$instance->frontend->enqueue_styles();
        wp_print_styles();
        echo '<style>html,body{margin:0!important;background:white;color:#25484a;font:17px/1.45 system-ui}main{padding:20px}.sample{display:grid;gap:14px;margin-bottom:12px}.columns{grid-template-columns:1fr 1fr}.sample h2{font:600 29px/1.1 Georgia;margin:0 0 7px}.sample p{margin:0}.photos{display:flex;gap:8px;overflow:hidden}.photos img{width:0;flex:1;min-width:0;height:116px;object-fit:contain}.video,.file{border-radius:5px;padding:20px;background:#edf4f3}.video{display:grid;place-items:center;background:#24484b;color:white;font-size:30px;height:85px}</style></head><body><main>';
        echo $html . '</main></body></html>';
        exit;
    }

    private static function library_screen(): void {
        $section = ['section' => 'bibliotheque'];
        $is_layout = ($_GET['type'] ?? '') === 'layout';
        $type = $is_layout ? Library::LAYOUT : Library::COMPONENT;
        $id = absint($_GET['item'] ?? 0);
        $post = $id ? get_post($id) : null;
        if ($id && (!$post || $post->post_type !== $type)) wp_die('Modèle introuvable.', '', ['response' => 404]);
        echo '<nav class="tccm-catalog-tabs" aria-label="Bibliothèque">';
        foreach (['component' => 'Sections', 'layout' => 'Compositions'] as $tab => $label) {
            echo '<a ' . (($tab === 'layout') === $is_layout ? 'aria-current="page" ' : '') . 'href="' . esc_url(self::url($section + ['type' => $tab])) . '">' . $label . '</a>';
        }
        echo '</nav>';
        $new = isset($_GET['new']);
        $can_create = !$is_layout && Components::available() && \Elementor\Modules\Components\Components_Access_Controller::can_create();
        if ($new && !$is_layout && !$post) {
            if (!$can_create) wp_die('Création indisponible.', '', ['response' => 403]);
            echo '<section class="tccm-pub-panel tccm-creation"><h2>Créer une section</h2>';
            self::form('tccm_component_create');
            echo '<label for="tccm-section-title">Nom de la section</label><input id="tccm-section-title" name="title" required minlength="2" maxlength="200" autofocus>';
            echo '<div class="tccm-form-actions"><button class="tccm-action tccm-primary" type="submit">Créer avec Elementor</button>';
            self::action_link('Annuler', $section);
            echo '</div></form></section>';
            return;
        }
        $designs = Library::designs();
        $catalog = $is_layout ? Library::layouts() : Components::catalog(true) + $designs;
        if (!$post && !($is_layout && ($new || isset($_GET['source'])))) {
            self::catalog($section, $catalog, $is_layout, $can_create);
            return;
        }
        $source = $catalog[sanitize_key($_GET['source'] ?? '')] ?? [];
        $data = $post ? json_decode($post->post_content, true) : ($source['sections'] ?? []);
        $rows = $is_layout ? $data : ($data['parts'] ?? []);
        $choices = $is_layout ? array_map(static fn($d) => $d['name'], $designs) : Library::parts();
        echo '<section class="tccm-pub-panel" id="tccm-composer"><h2>' . ($is_layout ? ($post ? 'Modifier la composition' : 'Nouvelle composition') : 'Modifier la section Gutenberg') . '</h2>';
        self::form('tccm_publication_library');
        echo '<input type="hidden" name="type" value="' . ($is_layout ? 'layout' : 'component') . '"><input type="hidden" name="item" value="' . $id . '"><input type="hidden" name="revision" value="' . esc_attr($post ? self::revision($post) : '') . '">';
        echo '<label>Nom <input required name="title" value="' . esc_attr($post ? $post->post_title : ($source['name'] ?? '')) . '"></label>';
        if (!$is_layout) {
            echo '<label>Disposition <select name="layout"><option value="stack">Une colonne</option><option value="columns" ' . selected($data['layout'] ?? '', 'columns', false) . '>Deux colonnes</option></select></label>';
        }
        echo '<div class="tccm-composer"><div><h3>' . ($is_layout ? 'Ajouter une section' : 'Ajouter un champ') . '</h3><div class="tccm-palette">';
        foreach ($choices as $key => $label) {
            echo '<button type="button" data-add="' . esc_attr($key) . '">' . ($is_layout ? self::thumb($key) : '') . '<span>' . esc_html($label) . '</span></button>';
        }
        echo '</div></div><div><h3>Ordre de lecture</h3><ol data-composition>';
        foreach ($rows as $key) {
            if (!isset($choices[$key])) continue;
            echo '<li data-key="' . esc_attr($key) . '"><input type="hidden" name="parts[]" value="' . esc_attr($key) . '">' . ($is_layout ? self::thumb($key) : '') . '<strong>' . esc_html($choices[$key]) . '</strong></li>';
        }
        echo '</ol><p role="status" class="screen-reader-text"></p></div></div><div class="tccm-form-actions"><button type="submit" class="tccm-action tccm-primary">Enregistrer dans la bibliothèque</button>';
        self::action_link('Retour à la liste', $section + ['type' => $is_layout ? 'layout' : 'component']);
        echo '</div></form></section>';
        wp_enqueue_script('tccm-publication-library');
    }

    private static function catalog(array $section, array $catalog, bool $is_layout, bool $can_create): void {
        echo '<section class="tccm-catalog"><header class="tccm-catalog-head"><h2>' . ($is_layout ? 'Compositions d’article' : 'Sections réutilisables') . '</h2>';
        if ($is_layout || $can_create) {
            self::action_link($is_layout ? 'Nouvelle composition' : 'Créer une section', $section + ['type' => $is_layout ? 'layout' : 'component', 'new' => 1], true);
        }
        echo '</header><div class="tccm-catalog-grid">';
        foreach ($catalog as $ref => $entry) {
            $button = '';
            $note = '';
            if (isset($entry['component'])) {
                $doc = \Elementor\Plugin::$instance->documents->get($entry['component']);
                $button = '<a href="' . esc_url($doc->get_edit_url()) . '">Modifier avec Elementor</a>';
                $note = get_post_status($entry['component']) === 'draft' ? 'Brouillon' : 'Publié';
            } elseif ($is_layout || preg_match('/^section-\d+$/', $ref)) {
                $params = $section + ['type' => $is_layout ? 'layout' : 'component', 'source' => $ref];
                $custom = preg_match('/^(section|layout)-(\d+)$/', $ref, $match);
                if ($custom) $params['item'] = $match[2];
                $button = '<a href="' . esc_url(self::url($params)) . '">' . ($custom ? 'Modifier' : 'Créer une variante') . '</a>';
            }
            echo '<article class="tccm-catalog-card"><h3>' . esc_html($entry['name']) . '</h3>';
            echo self::thumb($ref, $is_layout);
            if ($note || $button) {
                echo '<footer>';
                if ($note) echo '<small>' . esc_html($note) . '</small>';
                echo $button . '</footer>';
            }
            echo '</article>';
        }
        echo '</div></section>';
    }

    private static function revision($post): string {
        return hash('sha256', $post->post_title . "\0" . $post->post_content);
    }

    public static function save(): void {
        self::authorize('tccm_publication_library', Library::MANAGE);
        $is_layout = ($_POST['type'] ?? '') === 'layout';
        $type = $is_layout ? Library::LAYOUT : Library::COMPONENT;
        $id = absint($_POST['item'] ?? 0);
        $post = $id ? get_post($id) : null;
        if ($id && (!$post || $post->post_type !== $type || !hash_equals(self::revision($post), (string) ($_POST['revision'] ?? '')))) {
            wp_die('Ce modèle a changé. Rouvrez-le avant de reprendre vos modifications.', '', ['response' => 409]);
        }
        $title = sanitize_text_field(wp_unslash($_POST['title'] ?? ''));
        $parts = (array) wp_unslash($_POST['parts'] ?? []);
        $choices = $is_layout ? Library::designs() : Library::parts();
        if (!$title || !$parts || count($parts) > 80 || array_filter($parts, static fn($p) => !is_string($p) || !isset($choices[$p]))) {
            wp_die('Renseignez un nom et des éléments valides.', '', ['response' => 400]);
        }
        $data = $is_layout ? array_values($parts) : ['layout' => ($_POST['layout'] ?? '') === 'columns' ? 'columns' : 'stack', 'parts' => array_values($parts)];
        $id = wp_insert_post(wp_slash(['ID' => $id, 'post_title' => $title, 'post_type' => $type, 'post_status' => 'publish', 'post_content' => wp_json_encode($data)]), true);
        if (is_wp_error($id)) wp_die(esc_html($id->get_error_message()), '', ['response' => 500]);
        wp_safe_redirect(self::url(['section' => 'bibliotheque', 'type' => $is_layout ? 'layout' : 'component', 'item' => $id]), 303);
        exit;
    }
}
