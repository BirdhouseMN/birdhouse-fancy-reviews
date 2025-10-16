<?php
if (!defined('ABSPATH')) exit;

/**
 * Google Business Profile provider.
 * Relies on BFRV_Fetcher_GBP to handle auth, API calls, normalization, and location auto-mapping.
 */
class BFRV_Source_GBP implements BFRV_Source_Provider {

	public function label() {
		return 'Google Business Profile';
	}

	public function fetch_reviews($source_id, $lang, $limit, $min_rating) {
		$source_id  = is_string($source_id) || is_int($source_id) ? (string) $source_id : '';
		$lang       = is_string($lang) ? trim($lang) : '';
		$limit      = is_numeric($limit) ? max(0, (int) $limit) : 0;
		$min_rating = is_numeric($min_rating) ? (float) $min_rating : 0.0;

		if ($source_id === '') {
			return null;
		}

		$fetcher_file = dirname(__FILE__) . '/class-bfrv-fetcher-gbp.php';
		if (file_exists($fetcher_file)) require_once $fetcher_file;

		if (!class_exists('BFRV_Fetcher_GBP')) {
			return null;
		}

		$fetcher = new BFRV_Fetcher_GBP();

		$data = $fetcher->get_reviews([
			'location'   => $source_id, // accepts accounts/{acc}/locations/{loc} or locations/{loc}
			'lang'       => $lang,
			'page_size'  => ($limit > 0 ? min($limit, 100) : 0),
			'min_rating' => $min_rating,
		]);

		if (!is_array($data) || empty($data['reviews']) || !is_array($data['reviews'])) {
			return null;
		}

		$place_name = isset($data['place_name']) && is_string($data['place_name']) ? $data['place_name'] : '';
		$source_uri = isset($data['source_uri']) && is_string($data['source_uri']) ? $data['source_uri'] : '';

		$reviews = array_filter($data['reviews'], function ($r) use ($min_rating) {
			if (!is_array($r)) return false;
			if ($min_rating > 0 && isset($r['rating'])) {
				return (float) $r['rating'] >= $min_rating;
			}
			return true;
		});

		if ($limit > 0 && count($reviews) > $limit) {
			$reviews = array_slice(array_values($reviews), 0, $limit);
		} else {
			$reviews = array_values($reviews);
		}

		return [
			$place_name,
			$reviews,
			$source_uri,
		];
	}
}
