<?php
if (!defined('ABSPATH')) exit;

class BFRV_Source_Places implements BFRV_Source_Provider {
    public function label() {
        return 'Google Places';
    }

    public function fetch_reviews($source_id, $lang, $limit, $min_rating) {
        if (!class_exists('BFRV_Fetcher')) {
            // Defensive load if plugin bootstrap changes
            $fetcher_path = dirname(__FILE__) . '/class-bfrv-fetcher.php';
            if (file_exists($fetcher_path)) {
                require_once $fetcher_path;
            }
        }
        if (!class_exists('BFRV_Fetcher')) return null;
        return BFRV_Fetcher::get_reviews_data($source_id, $lang, $limit, $min_rating);
    }
}
