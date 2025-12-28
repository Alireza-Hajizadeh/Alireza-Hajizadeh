<?php
// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// ==========================================
// Admin Settings Page UI
// ==========================================

add_action('admin_menu', 'mns_register_bot_settings_page');
function mns_register_bot_settings_page() {
    add_submenu_page('edit.php?post_type=product', 'تنظیمات ربات قیمت', 'تنظیمات ربات', 'manage_woocommerce', 'mns-pricing-bot', 'mns_render_bot_settings_page');
}

function mns_render_bot_settings_page() {
    // Save settings
    if (isset($_POST['mns_bot_save_settings'])) {
        check_admin_referer('mns_bot_settings_nonce');

        $general_settings = [
            'cron_freq' => sanitize_text_field($_POST['mns_cron_freq']),
            'cron_hour' => intval($_POST['mns_cron_hour']),
            'rate_limit' => intval($_POST['mns_rate_limit']),
            'scraper_api_key' => sanitize_text_field(trim($_POST['mns_scraper_api_key']))
        ];
        $telegram_settings = [
            'tg_token' => sanitize_text_field($_POST['mns_tg_token']),
            'tg_chat_id' => sanitize_text_field($_POST['mns_tg_chat_id'])
        ];

        update_option('mns_bot_general_settings', $general_settings);
        update_option('mns_bot_telegram_settings', $telegram_settings);
        mns_reschedule_cron_job($general_settings['cron_freq'], $general_settings['cron_hour']);
        echo '<div class="notice notice-success is-dismissible"><p>تنظیمات ذخیره شد.</p></div>';
    }

    if (isset($_POST['mns_force_run_bot'])) {
        check_admin_referer('mns_bot_settings_nonce');
        wp_schedule_single_event(time(), 'mns_daily_price_update_event');
        echo '<div class="notice notice-info is-dismissible"><p>دستور اجرای دستی صادر شد. گزارش به زودی به تلگرام ارسال خواهد شد.</p></div>';
    }

    if (isset($_POST['mns_test_telegram'])) {
        check_admin_referer('mns_bot_settings_nonce');
        $response = mns_send_telegram_message("✅ این یک پیام آزمایشی از طرف ربات قیمت‌گذار شماست.", false);
        if (is_wp_error($response)) {
            echo '<div class="notice notice-error is-dismissible"><p><b>خطا:</b> ' . $response->get_error_message() . '</p></div>';
        } else {
            echo '<div class="notice notice-success is-dismissible"><p>پیام آزمایشی با موفقیت ارسال شد.</p></div>';
        }
    }

    $general_settings = get_option('mns_bot_general_settings', ['cron_freq' => 'daily', 'cron_hour' => 10, 'rate_limit' => 30, 'scraper_api_key' => '']);
    $telegram_settings = get_option('mns_bot_telegram_settings', ['tg_token' => '', 'tg_chat_id' => '']);
    $active_tab = isset($_GET['tab']) ? $_GET['tab'] : 'general';
    ?>
    <div class="wrap" style="direction: rtl; text-align: right;">
        <h1>تنظیمات ربات قیمت‌گذاری</h1>
        <h2 class="nav-tab-wrapper">
            <a href="?post_type=product&page=mns-pricing-bot&tab=general" class="nav-tab <?php echo $active_tab == 'general' ? 'nav-tab-active' : ''; ?>">عمومی و اسکرپر</a>
            <a href="?post_type=product&page=mns-pricing-bot&tab=telegram" class="nav-tab <?php echo $active_tab == 'telegram' ? 'nav-tab-active' : ''; ?>">تلگرام</a>
            <a href="?post_type=product&page=mns-pricing-bot&tab=logs" class="nav-tab <?php echo $active_tab == 'logs' ? 'nav-tab-active' : ''; ?>">گزارش‌ها و وضعیت</a>
        </h2>
        <form method="post" action="">
            <?php wp_nonce_field('mns_bot_settings_nonce'); ?>

            <?php if ($active_tab == 'general'): ?>
                <h3>تنظیمات اصلی</h3>
                <table class="form-table">
                    <tr><th>دوره زمانی اجرا</th><td><select name="mns_cron_freq">
                        <option value="disabled" <?php selected($general_settings['cron_freq'], 'disabled'); ?>>غیرفعال</option>
                        <option value="hourly" <?php selected($general_settings['cron_freq'], 'hourly'); ?>>هر ساعت</option>
                        <option value="twicedaily" <?php selected($general_settings['cron_freq'], 'twicedaily'); ?>>هر ۱۲ ساعت</option>
                        <option value="daily" <?php selected($general_settings['cron_freq'], 'daily'); ?>>روزانه</option>
                    </select></td></tr>
                    <tr><th>ساعت اجرا (روزانه)</th><td><select name="mns_cron_hour">
                        <?php for($i=0; $i<=23; $i++): ?><option value="<?php echo $i; ?>" <?php selected($general_settings['cron_hour'], $i); ?>><?php echo str_pad($i, 2, "0", STR_PAD_LEFT) . ":00"; ?></option><?php endfor; ?>
                    </select></td></tr>
                    <tr><th>محدودیت پردازش</th><td><input type="number" name="mns_rate_limit" value="<?php echo esc_attr($general_settings['rate_limit']); ?>" min="10" max="200" /><p class="description">حداکثر محصولات پردازشی در دقیقه.</p></td></tr>
                </table>
                <hr>
                <h3>تنظیمات اسکرپر (Scraper)</h3>
                 <table class="form-table">
                    <tr><th>کلید API اسکرپر</th><td><input type="text" name="mns_scraper_api_key" value="<?php echo esc_attr($general_settings['scraper_api_key']); ?>" style="width: 100%; direction: ltr;" /><p class="description">یک کلید API از <a href="https://scrapingbee.com" target="_blank">ScrapingBee</a> برای استخراج قیمت از سایت‌های JavaScript-based وارد کنید.</p></td></tr>
                </table>
            <?php elseif ($active_tab == 'telegram'): ?>
                <h3>تنظیمات تلگرام</h3>
                <table class="form-table">
                    <tr><th>توکن ربات تلگرام</th><td><input type="text" name="mns_tg_token" value="<?php echo esc_attr($telegram_settings['tg_token']); ?>" style="width: 100%; direction: ltr;" /></td></tr>
                    <tr><th>شناسه چت</th><td><input type="text" name="mns_tg_chat_id" value="<?php echo esc_attr($telegram_settings['tg_chat_id']); ?>" style="width: 100%; direction: ltr;" /><p class="description">شناسه گروه یا کانال برای دریافت گزارش.</p></td></tr>
                </table>
                <p class="submit"><input type="submit" name="mns_test_telegram" class="button button-secondary" value="ارسال پیام آزمایشی"></p>
            <?php elseif ($active_tab == 'logs'): ?>
                <h3>وضعیت و گزارش‌ها</h3>
                <div style="background: #fff; padding: 20px; border: 1px solid #ccd0d4;">
                    <p><strong>زمان فعلی سرور:</strong> <?php echo date('Y-m-d H:i:s'); ?></p>
                    <p><strong>اجرای بعدی:</strong> <?php $ts = wp_next_scheduled('mns_daily_price_update_event'); echo $ts ? date('Y-m-d H:i:s', $ts) : 'غیرفعال'; ?></p>
                    <p><input type="submit" name="mns_force_run_bot" class="button button-secondary" value="🚀 اجرای دستی کل فرآیند"></p>
                </div><br>
                <h3>آخرین گزارش:</h3>
                <textarea style="width:100%; height:400px; direction:ltr; text-align:left;" readonly><?php echo esc_textarea(get_option('mns_last_update_log', '')); ?></textarea>
            <?php endif; ?>
            <p class="submit"><input type="submit" name="mns_bot_save_settings" class="button button-primary" value="ذخیره تنظیمات"></p>
        </form>
    </div>
    <?php
}
