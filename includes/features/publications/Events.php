<?php

namespace TheCore\Collectivity\Publications;

use TheCore\Modules\Administration\ActionPolicies;
use TheCore\Modules\Administration\ActionRequests;
use TheCore\Modules\Administration\Workspace;
use TheCore_Collectivity_Event_Agenda as Agenda;
use WP_Error;

defined('ABSPATH') || exit;

final class Events
{
    const ACTION = 'publish-event';
    const INTENT = '_tccm_event_intent';
    const CANCELLED = '_tccm_event_cancelled';
    const FORM = 'tccm_event_save';

    public static function available(): bool
    {
        return class_exists(Agenda::class) && \TheCore_Collectivity_Management::instance()->is_module_active('event-agenda');
    }

    public static function intended(int $id): bool
    {
        return (bool) get_post_meta($id, self::INTENT, true) || get_post_meta($id, Agenda::META_ENABLED, true) === '1';
    }

    public static function record(int $id): bool
    {
        return self::intended($id) || (bool) get_post_meta($id, '_svj_event_record', true);
    }

    public static function setup(): void
    {
        add_action('admin_post_' . self::FORM, [__CLASS__, 'save']);
        add_filter('thecore_workflow_actions', [__CLASS__, 'actions']);
        add_filter('the_title', [__CLASS__, 'cancelled_title'], 11, 2);
    }

    public static function actions(array $actions): array
    {
        if (!self::available()) return $actions;
        $actions[self::ACTION] = [
            'group' => 'Agenda', 'label' => 'Publier un événement',
            'default' => static fn($user) => user_can($user, 'publish_posts') ? 'direct' : 'deny',
            'approval' => ['revision' => [__CLASS__, 'revision'], 'execute' => [__CLASS__, 'publish'], 'preview' => [__CLASS__, 'review_preview']],
        ];
        return $actions;
    }

    public static function mode(int $id): string
    {
        if (class_exists(ActionRequests::class) && ActionRequests::approving(self::ACTION, $id)) return 'direct';
        if (class_exists(ActionRequests::class) && ActionRequests::pending(self::ACTION, $id)) return 'pending';
        if (class_exists(ActionPolicies::class)) return ActionPolicies::rule(self::ACTION, wp_get_current_user(), $id)['mode'];
        return current_user_can('publish_posts') ? 'direct' : 'deny';
    }

    public static function revision(int $id): ?string
    {
        $post = get_post($id);
        if (!$post || $post->post_type !== 'post' || !self::intended($id)
            || in_array($post->post_status, ['trash', 'auto-draft'], true)) return null;
        $taxonomies = [Agenda::TAXONOMY_EVENT_PLACE, Agenda::TAXONOMY_EVENT_TYPE];
        $terms = [];
        foreach ($taxonomies as $taxonomy) {
            $terms[$taxonomy] = wp_get_object_terms($id, $taxonomy, ['fields' => 'ids', 'orderby' => 'term_id']);
        }
        $keys = [Agenda::META_START, Agenda::META_END, Agenda::META_SHOW_START_TIME, Agenda::META_SHOW_END_TIME,
            '_thumbnail_id', '_tccm_event_programme', '_thecore_galleries', self::CANCELLED];
        $meta = array_map(static fn($key) => get_post_meta($id, $key, true), $keys);
        return hash('sha256', wp_json_encode([$post->post_title, $post->post_content, $post->post_excerpt, $post->post_name, $meta, $terms]));
    }

    public static function publish(int $id)
    {
        if (self::mode($id) !== 'direct' || !self::revision($id)) {
            return new WP_Error('event_publication_denied', 'Tu ne peux pas publier cet événement.');
        }
        if (get_post_meta($id, Agenda::META_ENABLED, true) !== '1' || (int) get_post_meta($id, Agenda::META_START_TS, true) <= 0) {
            return new WP_Error('event_missing_date', 'Renseigne la date de début avant de publier.');
        }
        $result = wp_update_post(['ID' => $id, 'post_status' => 'publish'], true);
        if (is_wp_error($result)) return $result;
        return get_post_status($id) === 'publish' ?: new WP_Error('event_publication_failed', 'La publication n’a pas pu être confirmée.');
    }

    public static function cancelled_title(string $title, int $id): string
    {
        if (!is_admin() && $id && get_post_type($id) === 'post' && get_post_meta($id, self::CANCELLED, true)) {
            return sprintf('Annulé — %s', $title);
        }
        return $title;
    }

    public static function url(int $id = 0): string
    {
        return self::screen_url($id ? ['section' => 'evenement', 'evenement' => $id] : []);
    }

    public static function has_workspace_screen(): bool
    {
        return class_exists(Workspace::class) && isset(Workspace::available_screens()['agenda']);
    }

    private static function screen_url(array $params = []): string
    {
        if (self::has_workspace_screen()) return add_query_arg($params, Workspace::url('agenda'));
        return Screen::url($params + ['section' => 'agenda']);
    }

    public static function render_workspace(): void
    {
        if (!self::available() || !current_user_can(Library::WRITE)) wp_die('Accès refusé.', '', ['response' => 403]);
        wp_enqueue_style('tccm-publication');
        $section = sanitize_key($_GET['section'] ?? '');
        if ($section === 'nouvel-evenement') {
            self::form();
        } elseif ($section === 'evenement') {
            self::form(absint($_GET['evenement'] ?? 0));
        } elseif ($section === 'article') {
            $id = absint($_GET['article'] ?? 0);
            if (!self::record($id)) wp_die('Événement indisponible.', '', ['response' => 403]);
            Screen::article($id);
        } else {
            self::list();
        }
    }

    public static function list(): void
    {
        $filters = ['upcoming' => 'À venir', 'draft' => 'Brouillons', 'pending' => 'À valider', 'future' => 'Programmés', 'past' => 'Passés et annulés'];
        $filter = sanitize_key($_GET['event_status'] ?? '');
        if (!isset($filters[$filter])) $filter = 'upcoming';
        $page = max(1, absint($_GET['event_page'] ?? 1));
        $events = self::query($filter, $page);
        echo '<div class="tccm-editorial"><header class="tccm-editorial-head"><h1>Agenda</h1><a class="tccm-action tccm-primary" href="'
            . esc_url(self::screen_url(['section' => 'nouvel-evenement'])) . '">Créer un événement</a></header>';
        Listings::filters($filters, $filter, static fn($key) => self::screen_url(['event_status' => $key]), 'Filtrer les événements');
        echo '<section class="tccm-news" aria-label="Liste des événements">';
        $shown = 0;
        foreach ($events->posts as $post) {
            if (!current_user_can('edit_post', $post->ID)) continue;
            $shown++;
            $cancelled = get_post_meta($post->ID, self::CANCELLED, true);
            $state = $cancelled ? 'Annulé' : ($post->post_status === 'pending' ? 'À valider' : get_post_status_object($post->post_status)->label);
            $timestamp = (int) get_post_meta($post->ID, Agenda::META_START_TS, true);
            Listings::row($post, self::url($post->ID), $state, $cancelled ? 'cancelled' : $post->post_status,
                self::date_label($post->ID, $timestamp), $timestamp > 0 ? wp_date(DATE_ATOM, $timestamp) : '', Agenda::get_display_places($post->ID));
        }
        if (!$shown) echo '<p>Aucun événement dans cette liste.</p>';
        echo '</section>';
        Listings::pagination($events, $page, static fn($number) => self::screen_url(['event_status' => $filter, 'event_page' => $number]));
        echo '</div>';
    }

    private static function date_label(int $id, int $start): string
    {
        if ($start <= 0) return 'Date non renseignée';
        $end = (int) get_post_meta($id, Agenda::META_END_TS, true);
        $date = wp_date('j M Y', $start);
        $end_date = $end > 0 ? wp_date('j M Y', $end) : $date;
        if ($end_date !== $date) $date .= ' – ' . $end_date;
        $time = Agenda::get_display_time($id);
        return $time === '' ? $date : $date . ' · ' . $time;
    }

    private static function query(string $filter, int $page): \WP_Query
    {
        $args = [
            'post_type' => 'post', 'post_status' => in_array($filter, ['upcoming', 'past'], true) ? 'publish' : $filter,
            'posts_per_page' => 20, 'paged' => $page, 'orderby' => ['modified' => 'DESC', 'ID' => 'DESC'], 'ignore_sticky_posts' => true,
        ];
        if (!current_user_can('edit_others_posts')) $args['author'] = get_current_user_id();
        if ($filter !== 'upcoming' && $filter !== 'past') {
            $args['meta_query'] = ['relation' => 'OR',
                ['key' => self::INTENT, 'value' => '1'], ['key' => Agenda::META_ENABLED, 'value' => '1']];
            return new \WP_Query($args);
        }

        if ($filter === 'upcoming') {
            $args['meta_query'] = [
                'event_start' => ['key' => Agenda::META_START_TS, 'value' => 0, 'compare' => '>', 'type' => 'NUMERIC'],
            ];
            $args['orderby'] = ['event_start' => 'ASC', 'ID' => 'ASC'];
        }

        // Use the start date for sorting and test the other metadata without multiplying rows.
        $query = new \WP_Query();
        $now = time();
        $where = static function (string $sql, \WP_Query $current) use ($query, $filter, $now): string {
            if ($current !== $query) return $sql;
            global $wpdb;
            $meta = "SELECT 1 FROM {$wpdb->postmeta} WHERE post_id = {$wpdb->posts}.ID AND meta_key = %s";
            $enabled = $wpdb->prepare("EXISTS ($meta AND meta_value = '1')", Agenda::META_ENABLED);
            $upcoming_end = $wpdb->prepare("EXISTS ($meta AND CAST(meta_value AS SIGNED) >= %d)", Agenda::META_END_TS, $now);
            if ($filter === 'upcoming') {
                $has_end = $wpdb->prepare("EXISTS ($meta)", Agenda::META_END_TS);
                $start_alias = $current->meta_query->get_clauses()['event_start']['alias'];
                $future_start = $wpdb->prepare("CAST({$start_alias}.meta_value AS SIGNED) >= %d", $now);
                return $sql . " AND ($enabled AND ($upcoming_end OR (NOT $has_end AND $future_start)))";
            }
            $legacy = $wpdb->prepare("EXISTS ($meta)", '_svj_event_record');
            $cancelled = $wpdb->prepare("EXISTS ($meta AND meta_value = '1')", self::CANCELLED);
            $started = $wpdb->prepare("EXISTS ($meta AND CAST(meta_value AS SIGNED) > 0 AND CAST(meta_value AS SIGNED) < %d)", Agenda::META_START_TS, $now);
            return $sql . " AND ($cancelled OR ($legacy AND NOT $enabled) OR ($enabled AND $started AND NOT $upcoming_end))";
        };
        add_filter('posts_where', $where, 10, 2);
        try {
            $query->query($args);
        } finally {
            remove_filter('posts_where', $where, 10);
        }
        return $query;
    }

    public static function form(int $id = 0): void
    {
        $post = $id ? get_post($id) : null;
        if ($id && (!$post || $post->post_type !== 'post' || $post->post_status === 'trash' || !self::record($id) || !current_user_can('edit_post', $id))) {
            wp_die('Événement indisponible.', '', ['response' => 403]);
        }
        $published = $post && $post->post_status === 'publish';
        $cancelled = $id && get_post_meta($id, self::CANCELLED, true);
        $mode = self::mode($id);
        $notice = sanitize_key($_GET['result'] ?? '');
        ?>
        <div class="tccm-editorial">
            <a class="tccm-back" href="<?php echo esc_url(self::url()); ?>">← Agenda</a>
            <header class="tccm-editorial-head"><h1><?php echo esc_html($id ? ($post->post_title ?: 'Événement sans titre') : 'Créer un événement'); ?></h1></header>
            <?php
            $notices = ['saved' => 'Événement enregistré.', 'published' => 'Événement publié.', 'submitted' => 'Événement envoyé pour validation.', 'cancelled' => 'Événement annulé. Sa page publique reste accessible.'];
            if (isset($notices[$notice])) echo '<p class="tccm-event-notice" role="status">' . esc_html($notices[$notice]) . '</p>';
            if ($cancelled) echo '<p class="tccm-event-notice" role="status">Événement annulé.</p>';
            if ($mode === 'pending') {
                echo '<p class="tccm-event-notice" role="status">Cet événement est en attente de validation. <a href="' . esc_url(ActionRequests::url()) . '">Voir la demande</a></p>';
            }
            $error_key = self::FORM . '_' . get_current_user_id();
            $error = get_transient($error_key);
            $attempt = [];
            if (is_array($error) && $error['id'] === $id) {
                delete_transient($error_key);
                $attempt = $error['fields'];
                echo '<p class="tccm-event-error" role="alert">' . esc_html($error['message']) . '</p>';
            }
            if ($id) {
                $edit = Editor::managed($id) ? self::screen_url(['section' => 'article', 'article' => $id]) : get_edit_post_link($id, 'raw');
                $preview = $published ? get_permalink($id) : get_preview_post_link($post);
                echo '<div class="tccm-news-actions">';
                if ($mode !== 'pending') echo '<a class="tccm-action" href="' . esc_url($edit) . '">Modifier le contenu, l’image et le programme</a>';
                echo '<a class="tccm-action" target="_blank" rel="noopener" href="' . esc_url($preview) . '">' . ($published ? 'Voir sur le site' : 'Voir l’aperçu') . '</a></div>';
            }
            ?>
            <form class="tccm-event-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field(self::FORM . $id); ?>
                <input type="hidden" name="action" value="<?php echo esc_attr(self::FORM); ?>">
                <input type="hidden" name="event" value="<?php echo esc_attr($id); ?>">
                <section>
                    <h2>Informations de l’événement</h2>
                    <label class="tccm-event-field">Titre <input name="event_title" required value="<?php echo esc_attr($attempt['event_title'] ?? $post->post_title ?? ''); ?>"></label>
                    <div class="tccm-event-grid">
                        <?php foreach (['start' => ['Début', Agenda::META_START, Agenda::META_SHOW_START_TIME], 'end' => ['Fin (facultative)', Agenda::META_END, Agenda::META_SHOW_END_TIME]] as $key => [$label, $meta, $time]) : ?>
                            <div>
                                <label class="tccm-event-field"><?php echo esc_html($label); ?>
                                    <input type="datetime-local" name="<?php echo esc_attr($key); ?>" value="<?php echo esc_attr($attempt[$key] ?? str_replace(' ', 'T', (string) get_post_meta($id, $meta, true))); ?>">
                                </label>
                                <label><input type="checkbox" name="<?php echo esc_attr('show_' . $key); ?>" value="1" <?php checked($attempt ? !empty($attempt['show_' . $key]) : get_post_meta($id, $time, true) !== '0'); ?>> Afficher l’heure</label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="tccm-event-grid">
                        <?php self::terms($id, Agenda::TAXONOMY_EVENT_PLACE, 'Lieu', $attempt); ?>
                        <?php self::terms($id, Agenda::TAXONOMY_EVENT_TYPE, 'Type d’événement', $attempt); ?>
                    </div>
                    <p class="tccm-event-hint">La date de début est obligatoire avant publication.</p>
                </section>
                <div class="tccm-news-actions tccm-event-buttons">
                    <?php if ($mode !== 'pending') : ?><button class="tccm-action" name="intent" value="save"><?php echo $published ? 'Enregistrer les modifications' : 'Enregistrer le brouillon'; ?></button><?php endif; ?>
                    <?php if ($id && !$published && in_array($mode, ['direct', 'review'], true)) : ?>
                        <button class="tccm-action tccm-primary" name="intent" value="publish"><?php echo $mode === 'review' ? 'Envoyer pour validation' : 'Publier l’événement'; ?></button>
                    <?php endif; ?>
                    <?php if ($published && $mode === 'direct') : ?>
                        <button class="tccm-action" name="intent" value="<?php echo $cancelled ? 'resume' : 'cancel'; ?>"><?php echo $cancelled ? 'Remettre dans l’agenda' : 'Annuler cet événement'; ?></button>
                    <?php endif; ?>
                </div>
            </form>
        </div>
        <?php
    }

    private static function terms(int $id, string $taxonomy, string $label, array $attempt): void
    {
        $terms = get_terms(['taxonomy' => $taxonomy, 'hide_empty' => false]);
        $selected = $attempt ? array_map('absint', (array) ($attempt['event_terms'][$taxonomy] ?? []))
            : ($id ? wp_get_object_terms($id, $taxonomy, ['fields' => 'ids']) : []);
        if (is_wp_error($terms) || is_wp_error($selected)) return;
        echo '<fieldset class="tccm-event-terms"><legend>' . esc_html($label) . '</legend>';
        if (!$terms) echo '<p>Aucun choix disponible.</p>';
        foreach ($terms as $term) {
            echo '<label><input type="checkbox" name="event_terms[' . esc_attr($taxonomy) . '][]" value="' . esc_attr($term->term_id) . '" '
                . checked(in_array($term->term_id, $selected, true), true, false) . '> ' . esc_html($term->name) . '</label>';
        }
        echo '</fieldset>';
    }

    public static function save(): void
    {
        if (!self::available() || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !current_user_can(Library::WRITE)) {
            wp_die('Accès refusé.', '', ['response' => 403]);
        }
        $id = absint($_POST['event'] ?? 0);
        check_admin_referer(self::FORM . $id);
        $input = wp_unslash($_POST);
        $work = static fn() => self::persist($id, $input);
        $result = class_exists(ActionRequests::class) ? ActionRequests::with_object($id, $work) : $work();
        if (is_wp_error($result)) {
            $fields = [];
            foreach (['event_title', 'start', 'end', 'show_start', 'show_end'] as $name) {
                if (isset($input[$name]) && is_string($input[$name])) $fields[$name] = substr(sanitize_text_field($input[$name]), 0, 500);
            }
            foreach ([Agenda::TAXONOMY_EVENT_PLACE, Agenda::TAXONOMY_EVENT_TYPE] as $taxonomy) {
                $fields['event_terms'][$taxonomy] = array_map('absint', array_slice((array) ($input['event_terms'][$taxonomy] ?? []), 0, 50));
            }
            set_transient(self::FORM . '_' . get_current_user_id(), ['id' => $id, 'message' => $result->get_error_message(), 'fields' => $fields], 120);
            $location = $id ? self::url($id) : self::screen_url(['section' => 'nouvel-evenement']);
        } else {
            $location = add_query_arg('result', $result['result'], self::url($result['id']));
        }
        wp_safe_redirect($location, 303);
        exit;
    }

    public static function persist(int $id, array $input)
    {
        $post = $id ? get_post($id) : null;
        if ($id && (!$post || $post->post_type !== 'post' || !self::record($id)
            || $post->post_status === 'trash' || !current_user_can('edit_post', $id))) {
            return new WP_Error('event_denied', 'Événement indisponible.');
        }
        $intent = $input['intent'] ?? '';
        if (!in_array($intent, ['save', 'publish', 'cancel', 'resume'], true) || (!$id && $intent !== 'save')) {
            return new WP_Error('invalid_event_action', 'Cette action est indisponible.');
        }
        $published = $post && $post->post_status === 'publish';
        $mode = self::mode($id);
        if ($mode === 'pending') return new WP_Error('event_in_review', 'Retire la demande en cours avant de modifier cet événement.');
        if (($published && $mode !== 'direct') || ($intent === 'publish' && !in_array($mode, ['direct', 'review'], true))
            || (in_array($intent, ['cancel', 'resume'], true) && !$published)) {
            return new WP_Error('event_denied', 'Tu n’as pas les droits nécessaires pour cette action.');
        }
        if ($intent === 'cancel') {
            update_post_meta($id, self::INTENT, '1');
            update_post_meta($id, self::CANCELLED, '1');
            update_post_meta($id, Agenda::META_ENABLED, '0');
            do_action('thecore_collectivity_event_saved', $id);
            return ['id' => $id, 'result' => 'cancelled'];
        }
        $title = sanitize_text_field($input['event_title'] ?? '');
        if ($title === '') return new WP_Error('event_title', 'Renseigne le titre de l’événement.');
        $cancelled = $id && get_post_meta($id, self::CANCELLED, true) && $intent !== 'resume';
        $dates = Agenda::validate_schedule($input['start'] ?? '', $input['end'] ?? '', ($published && !$cancelled) || $intent === 'publish');
        if (is_wp_error($dates)) return $dates;
        $terms = [];
        foreach ([Agenda::TAXONOMY_EVENT_PLACE, Agenda::TAXONOMY_EVENT_TYPE] as $taxonomy) {
            $selected = $input['event_terms'][$taxonomy] ?? [];
            if (!is_array($selected) || !current_user_can(get_taxonomy($taxonomy)->cap->assign_terms)) continue;
            $terms[$taxonomy] = array_values(array_filter(array_map('absint', $selected), static fn($term) => $term && term_exists($term, $taxonomy)));
        }
        if (!$id) {
            $id = Library::create_draft('brief', [self::INTENT => '1'], $title);
            if (is_wp_error($id) || !$id) return is_wp_error($id) ? $id : new WP_Error('event_save', 'Le brouillon n’a pas pu être créé.');
        }
        update_post_meta($id, self::INTENT, '1');
        if ($intent === 'resume') delete_post_meta($id, self::CANCELLED);
        Agenda::store_schedule($id, $dates, !empty($input['show_start']), !empty($input['show_end']), !$cancelled);
        foreach ($terms as $taxonomy => $selected) wp_set_object_terms($id, $selected, $taxonomy);
        $result = wp_update_post(wp_slash(['ID' => $id, 'post_title' => $title]), true);
        if (is_wp_error($result)) return $result;
        if ($intent !== 'publish') return ['id' => $id, 'result' => 'saved'];
        if ($mode === 'review') {
            $request = ActionRequests::submit(self::ACTION, $id);
            if (is_wp_error($request)) return $request;
            $result = wp_update_post(['ID' => $id, 'post_status' => 'pending'], true);
            return is_wp_error($result) ? $result : ['id' => $id, 'result' => 'submitted'];
        }
        $published = self::publish($id);
        return is_wp_error($published) ? $published : ['id' => $id, 'result' => 'published'];
    }

    public static function review_preview(int $id): string
    {
        $post = get_post($id);
        $programme = \TheCore_Collectivity_Event_Programme_Renderer::render($id);
        return '<!doctype html><html lang="fr"><meta charset="utf-8"><title>' . esc_html($post->post_title)
            . '</title><main><h1>' . esc_html($post->post_title) . '</h1><p>' . esc_html(Agenda::get_display_date($id) . ' ' . Agenda::get_display_time($id))
            . '</p><p>' . esc_html(Agenda::get_display_places($id)) . '</p>' . get_the_post_thumbnail($id, 'medium')
            . wp_kses_post(do_blocks($post->post_content)) . $programme . '</main></html>';
    }
}
