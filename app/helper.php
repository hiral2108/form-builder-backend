<?php

use App\Libraries\Shopifyapi;
use App\Models\AdminUser;

if (! function_exists('check_theme_embeded_status')) {
    function check_theme_embeded_status($shop, $token)
    {
        if (! Shopifyapi::isValidShopDomain($shop) || empty($token)) {
            return 0;
        }

        $userData = AdminUser::where('shop_url', $shop)->first();
        if (! $userData) {
            return 0;
        }

        $params = [
            'shop_domain' => $shop,
            'token' => $token,
            'api_key' => config('services.shopify.key'),
            'secret' => config('services.shopify.secret'),
        ];
        $shopifyapi = new Shopifyapi($params);

        $store_themes = $shopifyapi->directrequest($shop, $token, 'GET', '/admin/api/'.config('services.shopify.version').'/themes.json');
        $app_block_templates = ['product', 'collection', 'index'];
        $store_theme_id = '';

        if (isset($store_themes['themes']) && is_array($store_themes['themes'])) {
            foreach ($store_themes['themes'] as $store_theme) {
                if (isset($store_theme['role']) && $store_theme['role'] == 'main') {
                    $store_theme_id = $store_theme['id'] ?? '';
                    break;
                }
            }
        }
        $app_embeded_notification = 0;
        $setting_value = [];
        if ($store_theme_id !== '') {
            $store_theme_settings = $shopifyapi->directrequest($shop, $token, 'GET', '/admin/api/'.config('services.shopify.version').'/themes/'.$store_theme_id.'/assets.json?asset[key]=config/settings_data.json');
            if (isset($store_theme_settings['asset']['value'])) {
                $setting_value = json_decode($store_theme_settings['asset']['value'], true) ?: [];
            }
        }

        if (! empty($setting_value['current']['blocks']) && is_array($setting_value['current']['blocks'])) {
            foreach ($setting_value['current']['blocks'] as $blocks) {
                $blockType = (string) ($blocks['type'] ?? '');
                if ($blockType !== '' && strpos($blockType, (string) config('services.shopify.extension_id')) !== false) {
                    if (! empty($blocks['disabled']) && $blocks['disabled'] == 1) {
                        $app_embeded_notification = 1;
                    } else {
                        $app_embeded_notification = 2;
                    }
                }
            }
        }

        if ($app_embeded_notification == 0) {
            $app_embeded_notification = checkThemeAppBlock($userData);
        }

        if ($app_embeded_notification == 0) {
            $app_embeded_notification = 1;
        }

        if (config('app.check_theme_app_block') === true) {
            return $app_embeded_notification;
        } else {
            return 0;
        }

    }
}

if (! function_exists('checkThemeAppBlock')) {
    function checkThemeAppBlock($userData)
    {
        if (! $userData || ! Shopifyapi::isValidShopDomain($userData->shop_url) || empty($userData->token)) {
            return 0;
        }

        $params = [
            'shop_domain' => $userData->shop_url,
            'token' => $userData->token,
            'api_key' => config('services.shopify.key'),
            'secret' => config('services.shopify.secret'),
        ];
        $shopifyapi = new Shopifyapi($params);
        $acceptsAppBlock = 0;
        $store_themes = $shopifyapi->directrequest($userData->shop_url, $userData->token, 'GET', '/admin/api/'.config('services.shopify.version').'/themes.json');
        $app_block_templates = ['product', 'collection', 'index'];
        $store_theme_id = '';
        if (isset($store_themes['themes']) && is_array($store_themes['themes'])) {
            foreach ($store_themes['themes'] as $store_theme) {
                if (isset($store_theme['role']) && $store_theme['role'] == 'main') {
                    $store_theme_id = $store_theme['id'] ?? '';
                    break;
                }
            }

            if ($store_theme_id === '') {
                return 0;
            }

            foreach ($app_block_templates as $block_template) {
                $store_block_template_asset = $shopifyapi->directrequest($userData->shop_url, $userData->token, 'GET', '/admin/api/'.config('services.shopify.version').'/themes/'.$store_theme_id.'/assets.json?asset[key]=templates/'.$block_template.'.json');
                if (! empty($store_block_template_asset['asset']['value'])) {
                    $asset_value = json_decode($store_block_template_asset['asset']['value'], true);
                    if (! empty($asset_value['sections']) && is_array($asset_value['sections'])) {
                        foreach ($asset_value['sections'] as $key => $value) {
                            $sectionType = (string) ($value['type'] ?? '');
                            if ($key == 'main' && $sectionType !== '' && strpos($sectionType, 'main-') !== false) {
                                $store_block_liquid_asset = $shopifyapi->directrequest($userData->shop_url, $userData->token, 'GET', '/admin/api/'.config('services.shopify.version').'/themes/'.$store_theme_id.'/assets.json?asset[key]=sections/'.$sectionType.'.liquid');
                                $liquid_asset_value = $store_block_liquid_asset['asset']['value'] ?? '';
                                if ($liquid_asset_value === '') {
                                    continue;
                                }

                                $match = preg_match('/\{\%\s+schema\s+\%\}([\s\S]*?)\{\%\s+endschema\s+\%\}/m', $liquid_asset_value, $matches);
                                if (! $match || ! isset($matches[1])) {
                                    continue;
                                }

                                $schema = json_decode($matches[1], true);

                                if (is_array($schema) && array_key_exists('blocks', $schema) && is_array($schema['blocks'])) {
                                    foreach ($schema['blocks'] as $block) {
                                        if (array_key_exists('type', (array) $block) && $block['type'] === '@app') {
                                            $acceptsAppBlock = 1;
                                            break;
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
            }

        }

        return $acceptsAppBlock;
    }
}
if (! function_exists('checkThemeAppBlock')) {
    function checkThemeAppBlock($userData)
    {
        $params = [
            'shop_domain' => $userData->shop_url,
            'token' => $userData->token,
            'api_key' => config('services.shopify.key'),
            'secret' => config('services.shopify.secret'),
        ];
        $shopifyapi = new Shopifyapi($params);
        $acceptsAppBlock = 0;
        $store_themes = $shopifyapi->directrequest($userData->shop_url, $userData->token, 'GET', '/admin/api/'.config('services.shopify.version').'/themes.json');
        $app_block_templates = ['product', 'collection', 'index'];
        $store_theme_id = '';
        if (isset($store_themes['themes']) && ! empty($store_themes['themes'])) {
            foreach ($store_themes['themes'] as $store_theme) {
                if (isset($store_theme['role']) && $store_theme['role'] == 'main') {
                    $store_theme_id = $store_theme['id'];
                    break;
                }
            }

            foreach ($app_block_templates as $block_template) {
                $store_block_template_asset = $shopifyapi->directrequest($userData->shop_url, $userData->token, 'GET', '/admin/api/'.config('services.shopify.version').'/themes/'.$store_theme_id.'/assets.json?asset[key]=templates/'.$block_template.'.json');
                if (isset($store_block_template_asset['asset']) && $store_block_template_asset['asset']['value']) {
                    $asset_value = json_decode($store_block_template_asset['asset']['value'], true);
                    if (! empty($asset_value)) {
                        foreach ($asset_value['sections'] as $key => $value) {
                            if ($key == 'main' && strpos($value['type'], 'main-') !== false) {
                                $store_block_liquid_asset = $shopifyapi->directrequest($userData->shop_url, $userData->token, 'GET', '/admin/api/'.config('services.shopify.version').'/themes/'.$store_theme_id.'/assets.json?asset[key]=sections/'.$value['type'].'.liquid');
                                $liquid_asset_value = $store_block_liquid_asset['asset']['value'];

                                $pattern = '/\{\%\s+schema\s+\%\}([\s\S]*?)\{\%\s+endschema\s+\%\}/m';
                                $match = preg_match('/\{\%\s+schema\s+\%\}([\s\S]*?)\{\%\s+endschema\s+\%\}/m', $liquid_asset_value, $matches);

                                $schema = json_decode($matches[1], true);

                                if ($schema && array_key_exists('blocks', $schema)) {
                                    foreach ($schema['blocks'] as $block) {
                                        if (array_key_exists('type', (array) $block) && $block['type'] === '@app') {
                                            $acceptsAppBlock = 1;
                                            break;
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
            }

        }

        return $acceptsAppBlock;
    }
}

if(!function_exists('get_slack_message')) {
    function get_slack_message($pretext, $title, $text, $color) {
        if(config('services.slack.test_message')) {
            $channel = config('services.slack.channel');
            $username = "chirag";

            $url = config('services.slack.webhook_url');
            if (empty($url)) {
                return;
            }

            $args = array(
                'channel' => $channel,
                'username' => $username,
                'icon_emoji' => ":tada:",
                'icon_url' => "https://cdn3.iconfinder.com/data/icons/glypho-computers-andother-tech/64/user-spy-thief-glasses-hat-512.png",
                'attachments' => array(
                    array(
                        'text' => html_entity_decode($text),
                        'title' => html_entity_decode($title),
                        'pretext' => html_entity_decode($pretext),
                        'color' => $color,
                    ),
                ),
            );

            $headers = [
                'content-type' => 'application/json',
            ];

            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($args));
            $result = curl_exec($ch);
            curl_close($ch);
        }
    }
}

if(!function_exists('shortcode_atts')) {
    function shortcode_atts( $pairs, $atts ) {
        $atts = (array) $atts;
        $out  = array();
        foreach ( $pairs as $name => $default ) {
            if ( array_key_exists( $name, $atts ) ) {
                $out[ $name ] = $atts[ $name ];
            } else {
                $out[ $name ] = $default;
            }
        }
        return $out;
    }
}

if(!function_exists('get_default_form_field_setting')) {
    function get_default_form_field_setting() {
        return [
            'fields' => [],
            'selectedFieldId' => null,
            'submitButtonText' => "Submit",
            'submitButtonSize' => "lg",
            'submitButtonPlacement' => "center",
            'submitButtonContainerClass' => "",
            'submitButtonElementClass' => "",
        ];
    }
}

if(!function_exists('get_default_form_style_setting')) {
     function get_default_form_style_setting() {
         return [
             'formInfo' => [
                 'formTitle' => "",
                'formDescription' => "",
             ],
             'labelStyle' => [
                 'showLabel' => "show",
                'textColor' => "#1E293B",
                'fontSize' => 14,
                'fontWeight' => "medium",
             ],
             'inputStyle' => [
                'inputWidth' => "default",
                'inputSize' => "default",
                'inputBgColor' => "#FFFFFF",
                'inputTextColor' => "#1E293B",
                'inputBorderColor' => "#CCCCCC",
                'inputBorderWidth' => 1,
                'inputBorderRadius' => 12,
                'inputBoxShadowX' => 0,
                'inputBoxShadowY' => 0,
                'inputBoxShadowBlur' => 0,
                'inputBoxShadowOpacity' => 0,
                'inputBoxShadowColor' => "#000000",
                'inputPlaceholderColor' => "#5F6368",
                'inputBorderStyle' => "solid",
                'inputFontSize' => 14,
                'inputFontWeight' => "medium",
                'inputPaddingTop' => 8,
                'inputPaddingRight' => 12,
                'inputPaddingBottom' => 8,
                'inputPaddingLeft' => 12,
                'inputMarginTop' => 0,
                'inputMarginRight' => 0,
                'inputMarginBottom' => 0,
                'inputMarginLeft' => 0
             ],
             'buttonStyle' => [
                'btnBgColor' => "#0D9488",
                'btnTextColor' => "#FFFFFF",
                'btnBorderColor' => "#CBD5E1",
                'btnBorderWidth' => 0,
                'btnBorderRadius' => 8,
                'btnBoxShadowX' => 0,
                'btnBoxShadowY' => 0,
                'btnBoxShadowBlur' => 0,
                'btnBoxShadowOpacity' => 0,
                'btnBoxShadowColor' => "#000000",
                'btnBorderStyle' => "none",
                'btnFontSize' => 14,
                'btnFontWeight' => "medium",
                'btnPaddingTop' => 10,
                'btnPaddingRight' => 20,
                'btnPaddingBottom' => 10,
                'btnPaddingLeft' => 20,
                'btnMarginTop' => 0,
                'btnMarginRight' => 0,
                'btnMarginBottom' => 0,
                'btnMarginLeft' => 0,
             ],
             'formStyle' => [
                 'formBgColor' => "#FFFFFF",
             ],
             'formTitleStyle' => [
                'formTitleTextColor' => "#1E293B",
                'formTitlePaddingTop' => 4,
                'formTitlePaddingRight' => 0,
                'formTitlePaddingBottom' => 0,
                'formTitlePaddingLeft' => 0,
                'formTitleMarginTop' => 0,
                'formTitleMarginRight' => 0,
                'formTitleMarginBottom' => 0,
                'formTitleMarginLeft' => 0,
                'formTitleFontSize' => 16,
                'formTitleAlign' => "left"
             ],
             'formDescStyle' => [
                'formDescTextColor' => "#5F6368",
                'formDescPaddingTop' => 0,
                'formDescPaddingRight' => 0,
                'formDescPaddingBottom' => 0,
                'formDescPaddingLeft' => 0,
                'formDescMarginTop' => 0,
                'formDescMarginRight' => 0,
                'formDescMarginBottom' => 0,
                'formDescMarginLeft' => 0,
                'formDescFontSize' => 14,
                'formDescAlign' => "left",
             ]
         ];
     }
}

if(!function_exists('get_default_display_rule_setting')) {
    function get_default_display_rule_setting()
    {
        return [
            'form_type' => "sticky",
            'sticky_buttton_position' => "right",
            'sticky_button_alignment' => "middle",
            'cta_bg_color' => "#14B8A6",
            'cta_text_color' => "#FFFFFF",
            'button_text' => "Contact Us",
            'cta_icon' => "chat-lines",
            'cta_icon_size' => "54",
            'cta_custom_size' => "54",
            'cta_icon_position' => "right",
            'attention_effect' => "attention-none",
            'tooltip_bg_color' => "#14B8A6",
            'tooltip_text_color' => "#FFFFFF",
            'custom_cta_file' => "",
            'custom_cta_url' => ""
        ];
    }
}

if(!function_exists('get_default_submission_setting')) {
    function get_default_submission_setting() {
        return [
            'confirmationType' => "same_page",
            'messageToShow' => "Thank you! Your submission has been received successfully.",
            'customUrl' => "",
            'afterSubmission' => "hide_form",
            'saveToDatabase' => true,
            'sendEmail' => false,
            'emailSettings' => [
                'name' => "",
                'sendToEmail' => "",
                'subject' => "",
                'emailBody' => "",
                'replyTo' => "",
                'bcc' => "",
                'cc' => "",
                'selectedFields' => [],
            ],
        ];
    }
}

if(!function_exists('get_default_device_setting')) {
    function get_default_device_setting() {
        return [
            'has_desktop' => 1,
            'has_mobile' => 1
        ];
    }
}

if(!function_exists('get_default_time_delay_setting')) {
    function get_default_time_delay_setting() {
        return [
            'is_time_delay' => 0,
            'seconds' => 0
        ];
    }
}

if(!function_exists('get_default_scroll_based_setting')) {
    function get_default_scroll_based_setting() {
        return [
            'is_scroll_trigger' => 0,
            'scroll' => 0
        ];
    }
}

if(!function_exists('get_default_page_rule_setting')) {
    function get_default_page_rule_setting() {
        return [
            'has_page_rule' => 0,
            'rule_setting' => []
        ];
    }
}

if(!function_exists('get_default_date_time_setting')) {
    function get_default_date_time_setting() {
        return [
            'has_date_rule' => 0,
            'timezone' => '0',
            'rule_setting' => []
        ];
    }
}

if(!function_exists('get_default_day_hour_setting')) {
    function get_default_day_hour_setting() {
        return [
            'has_day_hour_rule' => 0,
            'timezone' => '0',
            'time_schedule' => [
                0 => [
                    'status' => 1,
                    'rule_setting' => [
                        [
                            'start_time' => '10:00',
                            'end_time' => '19:00'
                        ]
                    ]
                ],
                1 => [
                    'status' => 1,
                    'rule_setting' => [
                        [
                            'start_time' => '10:00',
                            'end_time' => '19:00'
                        ]
                    ]
                ],
                2 => [
                    'status' => 1,
                    'rule_setting' => [
                        [
                            'start_time' => '10:00',
                            'end_time' => '19:00'
                        ]
                    ]
                ],
                3 => [
                    'status' => 1,
                    'rule_setting' => [
                        [
                            'start_time' => '10:00',
                            'end_time' => '19:00'
                        ]
                    ]
                ],
                4 => [
                    'status' => 1,
                    'rule_setting' => [
                        [
                            'start_time' => '10:00',
                            'end_time' => '19:00'
                        ]
                    ]
                ],
                5 => [
                    'status' => 1,
                    'rule_setting' => [
                        [
                            'start_time' => '10:00',
                            'end_time' => '19:00'
                        ]
                    ]
                ],
                6 => [
                    'status' => 1,
                    'rule_setting' => [
                        [
                            'start_time' => '10:00',
                            'end_time' => '19:00'
                        ]
                    ]
                ]
            ]
        ];
    }
}

if(!function_exists('get_default_country_rule_setting')) {
    function get_default_country_rule_setting() {
        return [
            'has_country_rule' => 0,
            'countries' => []
        ];
    }
}


if (! function_exists('sanitize_rich_html')) {
    /**
     * Strip a merchant-supplied HTML fragment down to a safe formatting allowlist
     * (no scripts, event handlers, iframes, javascript: URLs, etc.).
     */
    function sanitize_rich_html($html): string
    {
        $html = is_string($html) ? trim($html) : '';
        if ($html === '') {
            return '';
        }

        $allowedTags = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'strike', 'span', 'a', 'ul', 'ol', 'li', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'pre', 'code', 'div', 'sub', 'sup', 'img'];
        $dropWithContent = ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'template', 'noscript', 'form', 'input', 'button', 'textarea', 'select', 'link', 'meta', 'base'];
        $allowedStyles = ['color', 'background-color', 'font-size', 'font-weight', 'font-style', 'text-align', 'text-decoration'];

        $previous = libxml_use_internal_errors(true);
        $doc = new DOMDocument;
        $doc->loadHTML('<?xml encoding="utf-8" ?><div id="sanitize-root">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $clean = function (DOMNode $node) use (&$clean, $allowedTags, $dropWithContent, $allowedStyles): void {
            foreach (iterator_to_array($node->childNodes) as $child) {
                if ($child instanceof DOMComment || $child instanceof DOMProcessingInstruction) {
                    $node->removeChild($child);

                    continue;
                }
                if (! $child instanceof DOMElement) {
                    continue;
                }

                $tag = strtolower($child->tagName);
                if (in_array($tag, $dropWithContent, true)) {
                    $node->removeChild($child);

                    continue;
                }

                $clean($child);

                if (! in_array($tag, $allowedTags, true)) {
                    while ($child->firstChild) {
                        $node->insertBefore($child->firstChild, $child);
                    }
                    $node->removeChild($child);

                    continue;
                }

                foreach (iterator_to_array($child->attributes) as $attr) {
                    $name = strtolower($attr->name);
                    $value = $attr->value;
                    $keep = false;

                    if ($name === 'href' && $tag === 'a') {
                        $keep = preg_match('/^\s*(https?:|mailto:|tel:)/i', $value) === 1;
                    } elseif (in_array($name, ['target', 'rel'], true) && $tag === 'a') {
                        $keep = true;
                    } elseif ($name === 'data-list' && $tag === 'li') {
                        $keep = in_array(strtolower(trim($value)), ['ordered', 'bullet', 'checked', 'unchecked'], true);
                    } elseif ($name === 'src' && $tag === 'img') {
                        // Images may only load over http(s) or be an inline raster image (never SVG).
                        $keep = preg_match('#^[[:space:]]*(https?://|data:image/(png|jpe?g|gif|webp);base64,)#i', $value) === 1;
                    } elseif ($name === 'alt' && $tag === 'img') {
                        $keep = true;
                    } elseif (in_array($name, ['width', 'height'], true) && $tag === 'img') {
                        $keep = preg_match('/^[0-9]{1,4}%?$/', $value) === 1;
                    } elseif ($name === 'class') {
                        $keep = preg_match('/^[\w\- ]*$/', $value) === 1;
                    } elseif ($name === 'style') {
                        $safe = [];
                        foreach (explode(';', $value) as $declaration) {
                            [$prop, $val] = array_pad(explode(':', $declaration, 2), 2, '');
                            $prop = strtolower(trim($prop));
                            $val = trim($val);
                            if (in_array($prop, $allowedStyles, true) && preg_match('/^[\w\s#%.,()\-]+$/', $val) === 1 && stripos($val, 'url') === false && stripos($val, 'expression') === false) {
                                $safe[] = $prop.': '.$val;
                            }
                        }
                        if ($safe) {
                            $child->setAttribute('style', implode('; ', $safe));
                            $keep = true;
                        }
                    }

                    if (! $keep) {
                        $child->removeAttribute($attr->name);
                    }
                }

                if ($tag === 'a' && $child->hasAttribute('href')) {
                    $child->setAttribute('rel', 'noopener noreferrer');
                }
            }
        };

        $root = $doc->getElementById('sanitize-root') ?? $doc->documentElement;
        $clean($root);

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        return $out;
    }
}

if (! function_exists('sanitize_redirect_url')) {
    /**
     * Only absolute http(s) URLs may be used as a post-submission redirect.
     */
    function sanitize_redirect_url($url): string
    {
        $url = is_string($url) ? trim($url) : '';
        if ($url === '' || preg_match('/[\x00-\x1f]/', $url)) {
            return '';
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true) && filter_var($url, FILTER_VALIDATE_URL) ? $url : '';
    }
}

if (! function_exists('parse_valid_date_range')) {
    /**
     * Validates start/end date strings (must be real calendar dates with start <= end).
     */
    function parse_valid_date_range($startDate, $endDate): ?array
    {
        if (! is_string($startDate) || ! is_string($endDate) || trim($startDate) === '' || trim($endDate) === '') {
            return null;
        }

        $startParsed = date_parse(trim($startDate));
        $endParsed = date_parse(trim($endDate));

        if (
            $startParsed['error_count'] > 0 || $startParsed['warning_count'] > 0 ||
            $endParsed['error_count'] > 0 || $endParsed['warning_count'] > 0 ||
            ! checkdate((int) $startParsed['month'], (int) $startParsed['day'], (int) $startParsed['year']) ||
            ! checkdate((int) $endParsed['month'], (int) $endParsed['day'], (int) $endParsed['year'])
        ) {
            return null;
        }

        $startTs = strtotime(trim($startDate));
        $endTs = strtotime(trim($endDate));
        if ($startTs === false || $endTs === false || $startTs > $endTs) {
            return null;
        }

        return [$startTs, $endTs];
    }
}
