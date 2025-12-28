<?php
// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// ==========================================
// Advanced Telegram Reporter
// ==========================================

function mns_get_telegram_credentials() {
    $settings = get_option('mns_bot_telegram_settings', []);
    return [
        'token'   => isset($settings['tg_token']) ? $settings['tg_token'] : '',
        'chat_id' => isset($settings['tg_chat_id']) ? $settings['tg_chat_id'] : ''
    ];
}

function mns_send_telegram_message($message, $async = true) {
    $creds = mns_get_telegram_credentials();
    if (empty($creds['token']) || empty($creds['chat_id'])) {
        return new WP_Error('missing_credentials', 'Telegram token or Chat ID is not configured.');
    }

    $url = "https://api.telegram.org/bot{$creds['token']}/sendMessage";
    $body = [
        'chat_id'                  => $creds['chat_id'],
        'text'                     => $message,
        'parse_mode'               => 'HTML',
        'disable_web_page_preview' => true,
    ];

    $args = [
        'body'      => $body,
        'timeout'   => 15,
        'blocking'  => !$async,
    ];

    return wp_remote_post($url, $args);
}

function mns_send_telegram_document($content, $caption = '', $filename = 'report.txt') {
    $creds = mns_get_telegram_credentials();
    if (empty($creds['token']) || empty($creds['chat_id'])) {
        return new WP_Error('missing_credentials', 'Telegram token or Chat ID is not configured.');
    }

    $upload_dir = get_temp_dir();
    $temp_file_path = trailingslashit($upload_dir) . $filename;

    if (false === file_put_contents($temp_file_path, $content)) {
        return new WP_Error('file_error', 'Could not write to temporary file.');
    }

    $url = "https://api.telegram.org/bot{$creds['token']}/sendDocument";
    $boundary = '------------------------' . md5(microtime(true));

    $payload = '';
    $payload .= "--$boundary\r\n";
    $payload .= "Content-Disposition: form-data; name=\"chat_id\"\r\n\r\n";
    $payload .= $creds['chat_id'] . "\r\n";

    if (!empty($caption)) {
        $payload .= "--$boundary\r\n";
        $payload .= "Content-Disposition: form-data; name=\"caption\"\r\n\r\n";
        $payload .= $caption . "\r\n";
        $payload .= "--$boundary\r\n";
        $payload .= "Content-Disposition: form-data; name=\"parse_mode\"\r\n\r\n";
        $payload .= "HTML\r\n";
    }

    $payload .= "--$boundary\r\n";
    $payload .= "Content-Disposition: form-data; name=\"document\"; filename=\"" . basename($filename) . "\"\r\n";
    $payload .= "Content-Type: text/plain\r\n\r\n";
    $payload .= file_get_contents($temp_file_path) . "\r\n";
    $payload .= "--$boundary--\r\n";

    $args = [
        'body'    => $payload,
        'headers' => [ 'Content-Type' => 'multipart/form-data; boundary=' . $boundary ],
        'timeout' => 30,
    ];

    $response = wp_remote_post($url, $args);
    unlink($temp_file_path);
    return $response;
}
