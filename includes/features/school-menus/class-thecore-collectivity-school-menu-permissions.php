<?php

use TheCore\Modules\Administration\ActionPolicies;
use TheCore\Modules\Administration\ActionRequests;

defined('ABSPATH') || exit;

final class TheCore_Collectivity_School_Menu_Permissions {
    const WEEK = 'school-menu-publish';
    const DESIGN = 'school-menu-design';
    const MODEL = 'school-menu-model-publish';
    const CHOICE = 'school-menu-model-choose';

    public static function actions(array $actions): array {
        $group = 'Menus scolaires';
        $actions[self::WEEK] = ['group' => $group, 'label' => 'Publier une semaine',
            'default' => static function ($user) {
                $type = get_post_type_object(TheCore_Collectivity_School_Menus_Data::POST_TYPE);
                return $type && user_can($user, $type->cap->publish_posts) ? 'direct' : 'deny';
            },
            'approval' => ['revision' => [__CLASS__, 'week_revision'], 'execute' => [__CLASS__, 'publish_week'],
                'preview' => [__CLASS__, 'week_preview']]];
        $actions[self::DESIGN] = ['group' => $group, 'label' => 'Créer et modifier un brouillon de modèle',
            'default' => static fn($user) => self::legacy_design($user) ? 'direct' : 'deny'];
        $actions[self::MODEL] = ['group' => $group, 'label' => 'Publier un modèle graphique',
            'default' => static fn($user) => self::legacy_design($user) ? 'direct' : 'deny',
            'approval' => ['revision' => [__CLASS__, 'model_revision'], 'execute' => ['TheCore_Collectivity_School_Menu_Themes', 'publish_draft'],
                'preview' => [__CLASS__, 'model_preview']]];
        $actions[self::CHOICE] = ['group' => $group, 'label' => 'Attribuer un modèle à une semaine',
            'default' => static function ($user) {
                $type = get_post_type_object(TheCore_Collectivity_School_Menus_Data::POST_TYPE);
                return self::legacy_design($user) || ($type && user_can($user, $type->cap->edit_posts)
                    && TheCore_Collectivity_School_Menus_Settings::catering_theme_choice_enabled()) ? 'direct' : 'deny';
            },
            'approval' => ['revision' => [__CLASS__, 'choice_revision'], 'execute' => [__CLASS__, 'approve_choice'],
                'preview' => [__CLASS__, 'week_preview']]];
        return $actions;
    }

    private static function legacy_design($user): bool {
        return user_can($user, 'manage_options') || (user_can($user, 'publish_tccm_school_menus') && user_can($user, 'edit_others_posts'));
    }

    public static function override(string $action, int $id = 0): ?string {
        if (!class_exists(ActionPolicies::class)) return null;
        $rule = ActionPolicies::rule($action, wp_get_current_user(), $id);
        return $rule['explicit'] ? $rule['mode'] : null;
    }

    public static function may_publish_week(int $id): bool {
        if (self::approving(self::WEEK, $id)) return true;
        if (self::waiting(self::WEEK, $id)) return false;
        $mode = self::override(self::WEEK, $id);
        return $mode === null || $mode === 'direct';
    }

    public static function approving(string $action, int $id): bool {
        return class_exists(ActionRequests::class) && ActionRequests::approving($action, $id);
    }

    public static function waiting(string $action, int $id): bool {
        return class_exists(ActionRequests::class) && ActionRequests::pending($action, $id) !== null;
    }

    public static function submit(string $action, int $id, array $payload = []) {
        return ActionRequests::submit($action, $id, $payload);
    }

    public static function write(int $id, callable $write) {
        if (class_exists(ActionRequests::class) && get_option(ActionPolicies::OPTION, [])) {
            return ActionRequests::with_object($id, $write);
        }
        return $write();
    }

    private static function week(int $id): ?array {
        $post = get_post($id);
        if (!$post || $post->post_type !== TheCore_Collectivity_School_Menus_Data::POST_TYPE || $post->post_status === 'trash') return null;
        $week = TheCore_Collectivity_School_Menus_Data::get($id);
        return $week ? ['id' => $id, 'post' => $post, 'week' => $week] : null;
    }

    public static function week_revision(int $id): ?string {
        $menu = self::week($id);
        return $menu ? hash('sha256', wp_json_encode([$menu['week'], TheCore_Collectivity_School_Menu_Themes::selected($id)])) : null;
    }

    public static function model_revision(int $id): ?string {
        $model = self::model($id);
        return $model ? hash('sha256', wp_json_encode($model)) : null;
    }

    private static function model(int $id): ?array {
        if (get_post_type($id) !== TheCore_Collectivity_School_Menu_Themes::POST_TYPE
            || !in_array(get_post_status($id), ['draft', 'publish'], true)
            || get_post_meta($id, '_tccm_theme_locked', true) === '1') return null;
        $model = get_post_meta($id, TheCore_Collectivity_School_Menu_Themes::META, true);
        return is_array($model) ? $model : null;
    }

    public static function choice_revision(int $id, array $payload): ?string {
        $week = self::week_revision($id);
        $choice = TheCore_Collectivity_School_Menu_Themes::choice($payload['theme_id']);
        return $week && !is_wp_error($choice) ? hash('sha256', wp_json_encode([$week, $choice])) : null;
    }

    public static function approve_choice(int $id, array $payload) {
        $theme = TheCore_Collectivity_School_Menu_Themes::choice($payload['theme_id']);
        if (is_wp_error($theme)) return $theme;
        TheCore_Collectivity_School_Menu_Themes::assign($id, $payload['theme_id'], $theme);
        return (int) get_post_meta($id, TheCore_Collectivity_School_Menu_Themes::CHOICE, true) === $payload['theme_id']
            && TheCore_Collectivity_School_Menu_Themes::selected($id) === $theme;
    }

    public static function publish_week(int $id) {
        $menu = self::week($id);
        if (!$menu || TheCore_Collectivity_School_Menus_Data::conflict($id, $menu['week']['start'])) {
            return new WP_Error('week_conflict', 'Cette semaine est indisponible ou déjà couverte par un autre menu.');
        }
        $saved = wp_update_post(['ID' => $id, 'post_status' => 'publish'], true);
        return is_wp_error($saved) ? $saved : get_post_status($id) === 'publish';
    }

    public static function week_preview(int $id, array $payload): string {
        $menu = self::week($id);
        if (!$menu) return '';
        $theme = isset($payload['theme_id']) ? TheCore_Collectivity_School_Menu_Themes::choice($payload['theme_id']) : TheCore_Collectivity_School_Menu_Themes::selected($id);
        if (is_wp_error($theme)) return '';
        return $theme && $theme['composition'] !== 'autumn-approved'
            ? TheCore_Collectivity_School_Menu_Themes::document($menu, $theme['theme'], true)
            : TheCore_Collectivity_School_Menus_Illustrated_Print::approved_document($menu, true, false);
    }

    public static function model_preview(int $id): string {
        $posts = get_posts(['post_type' => TheCore_Collectivity_School_Menus_Data::POST_TYPE, 'post_status' => 'publish', 'numberposts' => 1]);
        $week = $posts ? self::week($posts[0]->ID) : null;
        $theme = self::model($id);
        return $week && $theme ? TheCore_Collectivity_School_Menu_Themes::document($week, $theme, true) : '';
    }
}
