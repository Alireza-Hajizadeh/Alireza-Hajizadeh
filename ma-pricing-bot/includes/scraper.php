<?php
// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// ==========================================
// Advanced Scraper Engine V3 (with JS Support)
// ==========================================

function mns_get_site_configs() {
    return [
        'falnic.com'          => ['type' => 'xpath', 'pattern' => "//div[@class='price-holder']//span[contains(@class,'price')]"],
        'torob.com'           => ['type' => 'json-ld'],
        'emalls.ir'           => ['type' => 'xpath', 'pattern' => "//div[contains(@class,'price')]/span"],
        'itbazar.com'         => ['type' => 'xpath', 'pattern' => "//div[@class='product-price-box']//span[@class='price']"],
        'shabakehkaran.com'   => ['type' => 'xpath', 'pattern' => "//p[@class='price']//span[@class='woocommerce-Price-amount amount']/bdi"],
        'parsvira.com'        => ['type' => 'xpath', 'pattern' => "//p[@class='price']//span[@class='woocommerce-Price-amount amount']/bdi"],
        'rasamserver.com'     => ['type' => 'xpath', 'pattern' => "//p[@class='price']//span[@class='woocommerce-Price-amount amount']/bdi"],
        'ysorkh.net'          => ['type' => 'xpath', 'pattern' => "//p[contains(@class, 'price-final')]//span[@class='woocommerce-Price-amount amount']/bdi"],
        'mahanshabake.com'    => ['type' => 'xpath', 'pattern' => "//div[@class='price-box']//span[@class='price']"],
        'saprasanat.net'      => ['type' => 'xpath', 'pattern' => "//p[@class='price']//span[@class='woocommerce-Price-amount amount']/bdi"],
        'mrshabake.com'       => ['type' => 'xpath', 'pattern' => "//p[@class='price']//span[@class='woocommerce-Price-amount amount']/bdi"],
        'hpelka.com'          => ['type' => 'xpath', 'pattern' => "//div[@class='product-price']//span[@class='price-sales']"],
    ];
}

function mns_scrape_price($url) {
    $url = esc_url_raw(trim($url));
    if (empty($url)) return ['status' => 'error', 'price' => null, 'message' => 'URL is empty.'];

    $cache_key = 'mns_scrape_' . md5($url);
    if (false !== ($cached = get_transient($cache_key))) {
        $cached['message'] .= ' (cached)';
        return $cached;
    }

    $result = mns_perform_scraping($url);
    set_transient($cache_key, $result, HOUR_IN_SECONDS);
    return $result;
}

function mns_perform_scraping($url) {
    $general_settings = get_option('mns_bot_general_settings', []);
    $api_key = isset($general_settings['scraper_api_key']) ? $general_settings['scraper_api_key'] : '';

    $request_url = $url;
    $args = [
        'timeout'    => 45, // Increased timeout for API calls
        'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/91.0.4472.124 Safari/537.36',
        'sslverify'  => false,
    ];

    if (!empty($api_key)) {
        // Use the ScrapingBee API for JS rendering
        $request_url = 'https://app.scrapingbee.com/api/v1/';
        $query_params = [
            'api_key' => $api_key,
            'url' => $url,
            'render_js' => 'true', // The key parameter for JS rendering
            'block_resources' => 'false'
        ];
        $request_url = add_query_arg($query_params, $request_url);
    }

    $response = wp_remote_get($request_url, $args);

    if (is_wp_error($response)) {
        return ['status' => 'error', 'price' => null, 'message' => 'WP_Error: ' . $response->get_error_message()];
    }

    $html = wp_remote_retrieve_body($response);
    if (empty($html)) {
        return ['status' => 'error', 'price' => null, 'message' => 'HTML body is empty.'];
    }

    // Check for API errors from ScrapingBee
    if (strpos($html, 'usage limit') !== false) {
        return ['status' => 'error', 'price' => null, 'message' => 'Scraping API usage limit reached.'];
    }

    $configs = mns_get_site_configs();
    $host = str_ireplace('www.', '', parse_url($url, PHP_URL_HOST));
    $price = null;

    if (isset($configs[$host])) {
        if ($configs[$host]['type'] === 'json-ld') $price = mns_extract_from_json_ld($html);
        elseif ($configs[$host]['type'] === 'xpath') $price = mns_extract_from_xpath($html, $configs[$host]['pattern']);
    }

    if (empty($price)) {
        $price = mns_extract_from_json_ld($html);
        if (empty($price)) $price = mns_extract_from_xpath($html, "//meta[@property='product:price:amount']/@content");
        if (empty($price)) $price = mns_extract_from_xpath($html, "//meta[@itemprop='price']/@content");
    }

    if ($price && $price > 1000) {
        return ['status' => 'success', 'price' => $price, 'message' => 'Price found via ' . (!empty($api_key) ? 'API' : 'Direct Call')];
    }

    return ['status' => 'error', 'price' => null, 'message' => 'Price not found with any method.'];
}

function mns_extract_from_xpath($html, $xpath_query) {
    if (empty($html)) return null;
    libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    @$dom->loadHTML('<meta http-equiv="Content-Type" content="text/html; charset=utf-8">' . $html);
    $xpath = new DOMXPath($dom);
    $nodes = $xpath->query($xpath_query);
    libxml_clear_errors();
    if ($nodes && $nodes->length > 0) {
        $raw_price = $nodes->item(0)->nodeValue;
        $clean_price = preg_replace('/[^0-9.]/', '', mns_convert_fa_numbers($raw_price));
        if (!empty($clean_price)) return floatval($clean_price);
    }
    return null;
}

function mns_extract_from_json_ld($html) {
    preg_match_all('/<script type="application\/ld\+json">(.*?)<\/script>/is', $html, $matches);
    if (isset($matches[1])) {
        foreach ($matches[1] as $json_script) {
            $data = json_decode($json_script, true);
            if (isset($data['offers']['price'])) return floatval($data['offers']['price']);
            if (isset($data['offers']['lowPrice'])) return floatval($data['offers']['lowPrice']);
            if (isset($data['offers'][0]['price'])) return floatval($data['offers'][0]['price']);
        }
    }
    return null;
}

function mns_convert_fa_numbers($string) {
    $persian = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
    $arabic = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
    return str_replace(array_merge($persian, $arabic), range(0, 9), $string);
}
