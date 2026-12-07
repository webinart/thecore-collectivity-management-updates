<?php

namespace TheCore\Collectivity\Publications;

defined('ABSPATH') || exit;

final class Listings
{
    public static function filters(array $filters, string $active, callable $url, string $label): void
    {
        echo '<nav class="tccm-list-filters" aria-label="' . esc_attr($label) . '">';
        foreach ($filters as $key => $text) {
            echo '<a href="' . esc_url($url($key)) . '"' . ($key === $active ? ' aria-current="page"' : '') . '>' . esc_html($text) . '</a>';
        }
        echo '</nav>';
    }

    public static function row(\WP_Post $post, string $url, string $status, string $status_key, string $date, string $datetime = '', string $detail = ''): void
    {
        if ($url === '') return;
        $image = get_the_post_thumbnail($post, 'thumbnail', ['alt' => '', 'loading' => 'lazy']);
        echo '<a class="tccm-news-row" href="' . esc_url($url) . '"><span class="tccm-news-photo" aria-hidden="true">'
            . ($image ?: '<span class="tccm-news-paper"></span>') . '</span><strong>' . esc_html($post->post_title ?: 'Sans titre')
            . '</strong><span class="tccm-status" data-status="' . esc_attr($status_key) . '">' . esc_html($status) . '</span>';
        echo '<span class="tccm-list-info">';
        if ($datetime !== '') echo '<time datetime="' . esc_attr($datetime) . '">' . esc_html($date) . '</time>';
        else echo '<span>' . esc_html($date) . '</span>';
        if ($detail !== '') echo '<span>' . esc_html($detail) . '</span>';
        echo '</span><span class="tccm-row-arrow" aria-hidden="true">›</span></a>';
    }

    public static function pagination(\WP_Query $query, int $page, callable $url): void
    {
        $total = (int) $query->max_num_pages;
        if ($total < 2) return;
        echo '<nav class="tccm-list-pagination" aria-label="Pagination">';
        if ($page > 1) echo '<a class="tccm-action" href="' . esc_url($url($page - 1)) . '">Précédente</a>';
        echo '<span>' . sprintf('Page %d sur %d', $page, $total) . '</span>';
        if ($page < $total) echo '<a class="tccm-action" href="' . esc_url($url($page + 1)) . '">Suivante</a>';
        echo '</nav>';
    }
}
