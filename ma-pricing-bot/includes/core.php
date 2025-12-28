<?php
// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// ==========================================
// Core Plugin Logic
// ==========================================

// --- Cron Scheduling ---
add_action('init', 'mns_init_default_schedule');
function mns_init_default_schedule() {
    if (!wp_next_scheduled('mns_daily_price_update_event')) {
        $settings = get_option('mns_bot_general_settings', []);
        if (isset($settings['cron_freq']) && $settings['cron_freq'] !== 'disabled') {
             mns_reschedule_cron_job($settings['cron_freq'], $settings['cron_hour']);
        }
    }
}

function mns_reschedule_cron_job($frequency, $hour) {
    if ($timestamp = wp_next_scheduled('mns_daily_price_update_event')) {
        wp_unschedule_event($timestamp, 'mns_daily_price_update_event');
    }
    if ($frequency !== 'disabled') {
        $time = ($frequency === 'daily') ? strtotime("today $hour:00:00") : time();
        if ($time < time()) $time = strtotime("tomorrow $hour:00:00");
        wp_schedule_event($time, $frequency, 'mns_daily_price_update_event');
    }
}

// --- Product Custom Fields ---
add_action('woocommerce_product_options_pricing', 'mns_add_competitor_fields_simple');
function mns_add_competitor_fields_simple() {
    global $post;
    echo '<div class="options_group">';
    woocommerce_wp_text_input(['id' => '_mns_usd_cost', 'label' => 'قیمت خرید دلاری ($)', 'type' => 'number', 'custom_attributes' => ['step' => 'any', 'min' => '0']]);
    $links = array_filter(explode("\n", get_post_meta($post->ID, '_mns_competitor_links', true)));
    ?>
    <div class="form-field"><label>لینک‌های رقبا</label>
        <table class="wp-list-table widefat striped">
            <tbody id="mns-competitors-table-body">
                <?php foreach ($links as $link): ?>
                <tr><td><input type="url" name="_mns_competitor_links[]" style="width:100%" value="<?php echo esc_attr($link); ?>" /></td><td><a href="#" class="button button-secondary remove-row">حذف</a></td></tr>
                <?php endforeach; ?>
                <tr><td><input type="url" name="_mns_competitor_links[]" style="width:100%" /></td><td><a href="#" class="button button-secondary remove-row">حذف</a></td></tr>
            </tbody>
        </table>
        <button type="button" id="add-competitor-row" class="button button-secondary" style="margin-top:10px;">+ افزودن رقیب</button>
    </div>
    <?php
    echo '</div>';
}

add_action('woocommerce_product_after_variable_attributes', 'mns_add_competitor_fields_variable', 10, 3);
function mns_add_competitor_fields_variable($loop, $variation_data, $variation) {
    echo '<div class="options_group form-row form-row-full mns-variation-wrapper" style="padding:10px !important;">';
    woocommerce_wp_text_input(['id' => "_mns_usd_cost[{$loop}]", 'label' => 'قیمت خرید دلاری ($)', 'value' => get_post_meta($variation->ID, '_mns_usd_cost', true), 'wrapper_class' => 'form-row form-row-full', 'type' => 'number', 'custom_attributes' => ['step' => 'any', 'min' => '0']]);
    $links = array_filter(explode("\n", get_post_meta($variation->ID, '_mns_competitor_links', true)));
    $name = "_mns_competitor_links[{$loop}]";
    ?>
    <div class="form-row form-row-full"><label>لینک‌های رقبا (متغیر)</label>
        <table class="wp-list-table widefat striped"><tbody class="mns-variation-competitors-table-body">
            <?php foreach ($links as $link): ?>
            <tr><td><input type="url" name="<?php echo $name; ?>[]" style="width:100%" value="<?php echo esc_attr($link); ?>" /></td><td><a href="#" class="button button-secondary remove-variation-row">حذف</a></td></tr>
            <?php endforeach; ?>
            <tr><td><input type="url" name="<?php echo $name; ?>[]" style="width:100%" /></td><td><a href="#" class="button button-secondary remove-variation-row">حذف</a></td></tr>
        </tbody></table>
        <button type="button" class="button button-secondary add-variation-row" data-name="<?php echo $name; ?>" style="margin-top:10px;">+ افزودن رقیب</button>
    </div>
    <?php
    echo '</div>';
}

add_action('woocommerce_process_product_meta', 'mns_save_competitor_fields');
function mns_save_competitor_fields($post_id) {
    if (isset($_POST['_mns_usd_cost'])) update_post_meta($post_id, '_mns_usd_cost', sanitize_text_field($_POST['_mns_usd_cost']));
    if (isset($_POST['_mns_competitor_links'])) {
        $links = implode("\n", array_filter(array_map('esc_url_raw', $_POST['_mns_competitor_links'])));
        update_post_meta($post_id, '_mns_competitor_links', $links);
    }
}

add_action('woocommerce_save_product_variation', 'mns_save_variation_fields', 10, 2);
function mns_save_variation_fields($variation_id, $i) {
    if (isset($_POST['_mns_usd_cost'][$i])) update_post_meta($variation_id, '_mns_usd_cost', sanitize_text_field($_POST['_mns_usd_cost'][$i]));
    if (isset($_POST['_mns_competitor_links'][$i])) {
        $links = implode("\n", array_filter(array_map('esc_url_raw', $_POST['_mns_competitor_links'][$i])));
        update_post_meta($variation_id, '_mns_competitor_links', $links);
    }
}

add_action('admin_enqueue_scripts', 'mns_enqueue_admin_scripts');
function mns_enqueue_admin_scripts($hook) {
    if (in_array($hook, ['post.php', 'post-new.php']) && get_post_type() === 'product') {
        wp_enqueue_script('mns-admin-scripts', MA_PRICING_BOT_PLUGIN_URL . 'admin/js/admin-scripts.js', ['jquery'], MA_PRICING_BOT_VERSION, true);
    }
}

// --- Main Worker Logic ---
function mns_get_plugin_currency_rate() {
    $currency_post_id = 25731;

    $rate = get_post_meta($currency_post_id, '_mnswmc_currency_value', true);
    if (!$rate) $rate = get_post_meta($currency_post_id, '_mnswmc_currency_rate', true);
    if (!$rate) $rate = get_post_meta($currency_post_id, '_price', true);
    if (!$rate) $rate = get_post_meta($currency_post_id, '_regular_price', true);

    return ($rate && is_numeric($rate)) ? floatval($rate) : false;
}

add_action('mns_daily_price_update_event', 'mns_run_daily_update_worker');
function mns_run_daily_update_worker() {
    set_time_limit(0);
    if (get_transient('mns_bot_running')) return;
    set_transient('mns_bot_running', true, MINUTE_IN_SECONDS * 15);

    $usd_rate = mns_get_plugin_currency_rate();
    if (!$usd_rate) {
        mns_send_telegram_message("🚨 <b>خطا:</b> نرخ دلار قابل خواندن نیست.");
        delete_transient('mns_bot_running');
        return;
    }

    $rate_limit = get_option('mns_bot_general_settings', ['rate_limit' => 30])['rate_limit'];
    $processed_count = 0;

    $product_ids = get_transient('mns_remaining_products');
    if (false === $product_ids) {
        $product_ids = get_posts(['post_type' => ['product', 'product_variation'], 'posts_per_page' => -1, 'post_status' => 'publish', 'fields' => 'ids', 'meta_query' => [['key' => '_mns_competitor_links', 'value' => '', 'compare' => '!=']]]);
        update_option('mns_last_update_log', "🚀 شروع اجرا | نرخ دلار: " . number_format($usd_rate) . "\n---\n");
        set_transient('mns_run_stats', ['success' => 0, 'markup' => 0, 'error' => 0], HOUR_IN_SECONDS);
    }

    $logs = get_option('mns_last_update_log', '');
    $stats = get_transient('mns_run_stats');

    foreach ($product_ids as $pid) {
        if ($processed_count >= $rate_limit) {
            set_transient('mns_remaining_products', array_slice($product_ids, $processed_count), HOUR_IN_SECONDS);
            wp_schedule_single_event(time() + MINUTE_IN_SECONDS, 'mns_daily_price_update_event');
            delete_transient('mns_bot_running');
            return;
        }
        $processed_count++;

        $product = wc_get_product($pid);
        $usd_cost = get_post_meta($pid, '_mns_usd_cost', true);
        $links = array_filter(explode("\n", get_post_meta($pid, '_mns_competitor_links', true)));
        if (empty($usd_cost) || empty($links)) continue;

        $cost_toman = floatval($usd_cost) * $usd_rate;
        $prices = [];
        foreach ($links as $link) {
            $result = mns_scrape_price($link);
            if ($result['status'] === 'success') $prices[] = $result['price'];
        }

        $valid = array_filter($prices, function($p) use ($cost_toman){ return $p >= $cost_toman; });

        $final_price = 0;
        if (!empty($valid)) {
            $target = min($valid);
            $final_price = ($target - 10000 < $cost_toman) ? $cost_toman * 1.05 : $target - 10000;
        } elseif (!empty($prices)) {
            $stats['markup']++;
            $final_price = $cost_toman * 1.05;
        } else {
            $stats['error']++;
            $logs .= "خطا: " . $product->get_name() . " - قیمت رقیب یافت نشد.\n";
            // Consecutive Error Tracking
            $consecutive_errors = (int) get_post_meta($pid, '_mns_consecutive_errors', true) + 1;
            update_post_meta($pid, '_mns_consecutive_errors', $consecutive_errors);
            if ($consecutive_errors >= 3) {
                mns_send_telegram_message("⚠️ <b>هشدار خطای متوالی</b>\nمحصول: " . $product->get_name() . "\nاین محصول برای {$consecutive_errors} بار متوالی موفق به استخراج قیمت نشده است.");
                update_post_meta($pid, '_mns_consecutive_errors', 0); // Reset after alert
            }
            continue;
        }

        // Reset error counter on success
        delete_post_meta($pid, '_mns_consecutive_errors');

        if ($final_price > 0) {
            $final_price = floor($final_price / 1000) * 1000;
            if (abs($product->get_price() - $final_price) > 1) {
                $product->set_price($final_price);
                $product->set_regular_price($final_price);
                $product->save();
                $stats['success']++;
                $logs .= "آپدیت: " . $product->get_name() . " -> " . number_format($final_price) . "\n";
            }
        }
    }

    delete_transient('mns_remaining_products');
    update_option('mns_last_update_log', $logs . "\n🏁 پایان.");

    $caption = "🤖 <b>گزارش نهایی ربات</b>\n\n";
    $caption .= "✅ {$stats['success']} محصول آپدیت شد\n";
    $caption .= "🛡️ {$stats['markup']} محصول روی سود ۵٪ تنظیم شد\n";
    $caption .= "❌ {$stats['error']} محصول خطا داشت";
    mns_send_telegram_document($logs, $caption, 'report-' . date('Y-m-d') . '.txt');

    delete_transient('mns_run_stats');
    delete_transient('mns_bot_running');
}
