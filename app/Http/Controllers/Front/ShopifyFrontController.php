<?php

namespace App\Http\Controllers\Front;

use App\Http\Controllers\Controller;
use App\Mail\LeadMailTemplate;
use App\Mail\LimitMailTemplate;
use App\Models\AdminUser;
use App\Models\Plan;
use App\Models\Submission;
use App\Models\Widget;
use App\Models\WidgetSetting;
use App\Models\WidgetView;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class ShopifyFrontController extends Controller
{
    public function get_forms_data(Request $request)
    {
        $response = [
            'status' => 0,
            'message' => 'Invalid Request, Please try again',
        ];

        $shopName = $request->shop_name;
        $shopUrl = is_string($request->shop_url) ? $request->shop_url : '';
        $currentUrl = is_string($request->current_url) ? $request->current_url : '';
        if (! is_string($shopName) || trim($shopName) === '') {
            $response['widget_data'] = [];
            $response['message'] = 'Shop name is required';

            return response()->json($response, 422);
        }

        $allWidgets = [];
        if (! empty($shopName)) {
            $userData = AdminUser::where('identifier', $shopName)->orWhere('shop_url', $shopName)->first();
            if (! $userData) {
                $response['widget_data'] = [];
                $response['message'] = 'Shop not found';

                return response()->json($response, 404);
            }

            $planData = Plan::where('id', $userData->plan_id)->first();

            if (! empty($planData)) {
                if ($userData->visitors < $planData->visitors) {
                    $widgets = Widget::where('created_by', $userData->id)->where('is_deleted', 0)->where('widget_status', 1)->get();
                    $isProUser = ($userData->plan_id > 1);

                    foreach ($widgets as $key => $widget) {
                        $checkPageRules = $this->checkForPageRules($widget['unique_id'], $currentUrl, $shopUrl, $isProUser);
                        $widgetSetting = WidgetSetting::where('widget_id', $widget['unique_id'])->first();

                        if ($checkPageRules && isset($widgetSetting)) {
                            $widgetData = $this->set_defaults($widgetSetting);

                            // For Free Plan users, bypass Pro targeting rules
                            if (! $isProUser) {
                                $widgetData['page_rule_setting']['has_page_rule'] = 0;
                                $widgetData['date_time_setting']['has_date_rule'] = 0;
                                $widgetData['day_hour_setting']['has_day_hour_rule'] = 0;
                                $widgetData['country_rule_setting']['has_country_rule'] = 0;
                            }

                            $widgetData['id'] = $widget['unique_id'];
                            $widgetData['updated_at'] = strtotime($widget['updated_at']);

                            $allWidgets[] = $widgetData;
                        }
                    }
                }
            }

            $currentPlanDetail = Plan::where('id', $userData->plan_id)->first();
            if ($userData['is_sent_visitor_limit_mail'] == 0) {
                if (! empty($planData) && ! empty($currentPlanDetail) && config('services.slack.test_mail') == true) {
                    if ($userData->visitors == $planData->visitors) {
                        Mail::to($userData->email)->send(new LimitMailTemplate($userData, $currentPlanDetail, $userData->email, $userData->identifier));
                        $userData->is_sent_visitor_limit_mail = 1;
                        $userData->update();
                    }
                }
            }

        }

        $response['status'] = 1;
        $response['widget_data'] = $allWidgets;
        $response['message'] = 'widgets are loaded successfully';

        return response()->json($response, 200);
    }

    public function set_defaults($widget)
    {
        $defaultFormFieldSetting = get_default_form_field_setting();
        $defaultFormStyleSetting = get_default_form_style_setting();
        $defaultDisplayRuleSetting = get_default_display_rule_setting();
        $defaultSubmissionSetting = get_default_submission_setting();
        $defaultDeviceSetting = get_default_device_setting();
        $defaultTimeDelaySetting = get_default_time_delay_setting();
        $defaultScrollBasedSetting = get_default_scroll_based_setting();
        $defaultPageRuleSetting = get_default_page_rule_setting();
        $defaultDateTimeSetting = get_default_date_time_setting();
        $defaultDayHourSetting = get_default_day_hour_setting();
        $defaultCountryRuleSetting = get_default_country_rule_setting();

        $formFieldSetting = json_decode($widget->form_field_setting, true);
        $formStyleSetting = json_decode($widget->form_style_setting, true);
        $displayRuleSetting = json_decode($widget->display_rule_setting, true);
        $submissionSetting = json_decode($widget->submission_setting, true);
        $deviceSetting = json_decode($widget->devices, true);
        $timeDelaySetting = json_decode($widget->time_delay_setting, true);
        $scrollBasedSetting = json_decode($widget->scroll_based_setting, true);
        $pageRuleSetting = json_decode($widget->page_rule_setting, true);
        $dateTimeSetting = json_decode($widget->date_time_setting, true);
        $dayHourSetting = json_decode($widget->day_hour_setting, true);
        $countryRuleSetting = json_decode($widget->country_rule_setting, true);

        $widgetDataSetting = [];
        $widgetDataSetting['form_field_setting'] = shortcode_atts($defaultFormFieldSetting, $formFieldSetting);
        $widgetDataSetting['form_style_setting'] = shortcode_atts($defaultFormStyleSetting, $formStyleSetting);
        $widgetDataSetting['display_rule_setting'] = shortcode_atts($defaultDisplayRuleSetting, $displayRuleSetting);
        $widgetDataSetting['submission_setting'] = shortcode_atts($defaultSubmissionSetting, $submissionSetting);
        $widgetDataSetting['submission_setting']['messageToShow'] = sanitize_rich_html($widgetDataSetting['submission_setting']['messageToShow'] ?? '');
        $widgetDataSetting['submission_setting']['customUrl'] = sanitize_redirect_url($widgetDataSetting['submission_setting']['customUrl'] ?? '');
        // Notification recipients are merchant-private; the server reads them from its own copy on submit.
        foreach (['sendToEmail', 'cc', 'bcc', 'replyTo'] as $privateEmailKey) {
            unset($widgetDataSetting['submission_setting']['emailSettings'][$privateEmailKey]);
        }
        $widgetDataSetting['device_setting'] = shortcode_atts($defaultDeviceSetting, $deviceSetting);
        $widgetDataSetting['time_delay_setting'] = shortcode_atts($defaultTimeDelaySetting, $timeDelaySetting);
        $widgetDataSetting['scroll_based_setting'] = shortcode_atts($defaultScrollBasedSetting, $scrollBasedSetting);
        $widgetDataSetting['page_rule_setting'] = shortcode_atts($defaultPageRuleSetting, $pageRuleSetting);
        $widgetDataSetting['date_time_setting'] = shortcode_atts($defaultDateTimeSetting, $dateTimeSetting);
        $widgetDataSetting['day_hour_setting'] = shortcode_atts($defaultDayHourSetting, $dayHourSetting);
        $widgetDataSetting['country_rule_setting'] = shortcode_atts($defaultCountryRuleSetting, $countryRuleSetting);

        return $widgetDataSetting;
    }

    public function checkForPageRules($widgetId, $currentUrl, $shopUrl, $isProUser = true)
    {
        if (! $isProUser) {
            return true;
        }

        $widgetSettings = WidgetSetting::where('widget_id', $widgetId)->first();
        if (! empty($widgetSettings)) {
            $pageRuleSettings = json_decode($widgetSettings->page_rule_setting, true);
            if (! empty($pageRuleSettings) && $pageRuleSettings['has_page_rule'] == 1) {
                if (isset($pageRuleSettings['rule_setting']) && ! empty($pageRuleSettings['rule_setting'])) {
                    $pageRules = $pageRuleSettings['rule_setting'];
                    $url = strtolower((string) $currentUrl);
                    $site_base = rtrim(strtolower((string) $shopUrl), '/');
                    if ($site_base !== '' && str_starts_with($url, $site_base.'/')) {
                        $url = substr($url, strlen($site_base.'/'));
                    } elseif ($site_base !== '' && $url === $site_base) {
                        $url = '';
                    }
                    $url = trim($url, '/');

                    if (! empty($pageRules) && is_array($pageRules)) {
                        $is_shown_status = 1;
                        $is_hidden_status = 1;

                        foreach ($pageRules as $key => $rule) {
                            $rule_show_hide = $rule['rule_show_hide'];
                            if ($rule_show_hide == 'show_on') {
                                $is_shown_status = 0;
                                $link = trim(strtolower($rule['rule_value']));
                                $link = trim($link, '/');
                                $rule_type = $rule['url_rule'];
                                if ($link == '' && $url == '') {
                                    $is_shown_status = 1;
                                }

                                if (! empty($link) && ! empty($rule_type)) {
                                    switch ($rule_type) {
                                        /* checking for link is exists or not in URL */
                                        case 'contains':
                                            $index = strpos($url, $link);
                                            if ($index !== false) {
                                                $is_shown_status = 1;
                                            }
                                            break;
                                            /* checking for link is not exists in URL */
                                        case 'equal':
                                            if ($url === $link) {
                                                $is_shown_status = 1;
                                            }
                                            break;
                                            /* checking for link is exists in start or not */
                                        case 'begin':
                                            $length = strlen($link);
                                            $result = substr($url, 0, $length);
                                            if ($result == $link) {
                                                $is_shown_status = 1;
                                            }
                                            break;
                                            /* checking for link is exists in end or not */
                                        case 'end':
                                            $length = strlen($link);
                                            $result = substr($url, (-1) * $length);
                                            if ($result == $link) {
                                                $is_shown_status = 1;
                                            }
                                            break;
                                    }
                                }
                            }

                            if ($rule_show_hide == 'hide_on') {
                                $link = trim(strtolower($rule['rule_value']));
                                $link = trim($link, '/');
                                $rule_type = $rule['url_rule'];
                                if ($link == '' && $url == '') {

                                    $is_hidden_status = 0;
                                }

                                if (! empty($link) && ! empty($rule_type)) {
                                    switch ($rule_type) {
                                        /* checking for link is exists or not in URL */
                                        case 'contains':
                                            $index = strpos($url, $link);
                                            if ($index !== false) {
                                                $is_hidden_status = 0;
                                            }
                                            break;
                                            /* checking for link is not exists in URL */
                                        case 'equal':
                                            if ($url === $link) {
                                                $is_hidden_status = 0;
                                            }
                                            break;
                                            /* checking for link is exists in start or not */
                                        case 'begin':
                                            $length = strlen($link);
                                            $result = substr($url, 0, $length);
                                            if ($result == $link) {
                                                $is_hidden_status = 0;
                                            }
                                            break;
                                            /* checking for link is exists in end or not */
                                        case 'end':
                                            $length = strlen($link);
                                            $result = substr($url, (-1) * $length);
                                            if ($result == $link) {
                                                $is_hidden_status = 0;
                                            }
                                            break;
                                    }
                                }
                            }
                        }

                        if ($is_shown_status == 1 && $is_hidden_status == 1) {
                            return true;
                        } else {
                            return false;
                        }

                    }
                }
            } else {
                return true;
            }
        }

        return true;
    }

    /**
     * Submit form data and save to submissions table.
     */
    public function submit_form(Request $request): JsonResponse
    {
        foreach (['form_fields', 'email_fields'] as $jsonKey) {
            if (is_string($request->input($jsonKey))) {
                $decoded = json_decode($request->input($jsonKey), true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    $request->merge([$jsonKey => $decoded]);
                }
            }
        }

        $request->validate([
            'widget_id' => 'required|string',
            'form_fields' => 'present|array',
            'identifier' => 'nullable|string',
            'page_url' => 'nullable|string|max:2048',
            'device' => 'nullable|string|max:20',
            'email_fields' => 'nullable|array',
            'files' => 'nullable|array',
            'files.*' => 'file|max:10240|mimes:pdf,doc,docx,xls,xlsx,csv,txt,rtf,png,jpg,jpeg,gif,webp,zip',
        ]);

        if (strlen((string) json_encode([$request->form_fields, $request->input('email_fields', [])])) > 200000) {
            return response()->json([
                'status' => 0,
                'message' => 'Submission is too large',
            ], 413);
        }

        // The page URL ends up as a link in the merchant's email, so only http(s) URLs are kept.
        $pageUrl = sanitize_redirect_url($request->page_url) ?: null;

        $widget = Widget::where('unique_id', $request->widget_id)
            ->where('is_deleted', 0)
            ->where('widget_status', 1)
            ->first();

        if (! $widget) {
            return response()->json([
                'status' => 0,
                'message' => 'Widget not found or inactive',
            ], 404);
        }

        $device = $request->input('device');
        if ($device !== null) {
            $isMobile = $device === 'mobile';
        } else {
            $userAgent = $request->header('User-Agent', '');
            $isMobile = false;
            if (preg_match('/(android|bb\d+|meego).+mobile|avantgo|bada\/|blackberry|blazer|compal|elaine|fennec|hiptop|iemobile|ip(hone|od)|iris|kindle|lge |maemo|midp|mmp|mobile.+firefox|netfront|opera m(ob|in)i|palm( os)?|phone|p(ixi|re)\/|plucker|pocket|psp|series(4|6)0|symbian|treo|up\.(browser|link)|vodafone|wap|windows ce|xda|xiino/i', $userAgent)
                || preg_match('/1207|6310|6590|3gso|4thp|50[1-6]i|770s|802s|a wa|abac|ac(er|oo|s\-)|ai(ko|rn)|al(av|ca|co)|amoi|an(ex|ny|yw)|aptu|ar(ch|go)|as(te|us)|attw|au(di|\-m|r |s )|avan|be(ck|ll|nq)|bi(lb|rd)|bl(ac|az)|br(e|v)w|bumb|bw\-(n|u)|c55\/|capi|ccwa|cdm\-|cell|chtm|cldc|cmd\-|co(mp|nd)|craw|da(it|ll|ng)|dbte|dc\-s|devi|dica|dmob|do(c|p)o|ds(12|\-d)|el(49|ai)|em(l2|ul)|er(ic|k0)|esl8|ez([4-7]0|os|wa|ze)|fetc|fly(\-|_)|g1 u|g560|gene|gf\-5|g\-mo|go(\.w|od)|gr(ad|un)|haie|hcit|hd\-(m|p|t)|hei\-|hi(pt|ta)|hp( i|ip)|hs\-c|ht(c(\-| |_|a|g|p|s|t)|tp)|hu(aw|tc)|i\-(20|go|ma)|i230|iac( |\-|\/)|ibro|idea|ig01|ikom|im1k|inno|ipaq|iris|ja(t|v)a|jbro|jemu|jigs|kddi|keji|kgt( |\/)|klon|kpt |kwc\-|kyo(c|k)|le(no|xi)|lg( g|\/(k|l|u)|50|54|\-[a-w])|libw|lynx|m1\-w|m3ga|m50\/|ma(te|ui|xo)|mc(01|21|ca)|m\-cr|me(rc|ri)|mi(o8|oa|ts)|mmef|mo(01|02|bi|de|do|t(\-| |o|v)|zz)|mt(50|p1|v )|mwbp|mywa|n10[0-2]|n20[2-3]|n30(0|2)|n50(0|2|5)|n7(0(0|1)|10)|ne((c|m)\-|on|tf|wf|wg|wt)|nok(6|i)|nzph|o2im|op(ti|wv)|oran|owg1|p800|pan(a|d|t)|pdxg|pg(13|\-([1-8]|c))|phil|pire|pl(ay|uc)|pn\-2|po(ck|rt|se)|prox|psio|pt\-g|qa\-a|qc(07|12|21|32|60|\-[2-7]|i\-)|qtek|r380|r600|raks|rim9|ro(ve|zo)|s55\/|sa(ge|ma|mm|ms|ny|va)|sc(01|h\-|oo|p\-)|sdk\/|se(c(\-|0|1)|47|mc|nd|ri)|sgh\-|shar|sie(\-|m)|sk\-0|sl(id|b\-) |smart|sn(er|components)|so(ft|ny)|sp(01|h\-|v\-|v )|sy(01|mb)|t2(18|50)|t6(00|10|18)|ta(gt|lk)|tcl\-|tdg\-|tel(i|m)|tim\-|t\-mo|to(pl|sh)|ts(70|m\-|m3|m5)|tx\-9|up(\.b|g1|si)|utst|v400|v750|veri|vi(rg|te)|vk(40|5[0-3]|\-v)|vm40|voda|vulc|vx(52|53|60|61|70|80|81|83|85|98)|w3c(\-| )|webc|whit|wi(g |nc|nw)|wmlb|wonu|x700|yas\-|your|zeto|zte\-/i', substr($userAgent, 0, 4))) {
                $isMobile = true;
            }
        }

        // Fetch widget setting to get field & submission settings
        $widgetSetting = WidgetSetting::where('widget_id', $widget->unique_id)->first();
        if (! $widgetSetting) {
            return response()->json([
                'status' => 0,
                'message' => 'Form configuration not found',
            ], 422);
        }

        $uploadedFiles = (array) $request->file('files', []);

        $validated = $this->validateSubmissionFields(
            $widgetSetting,
            (array) $request->form_fields,
            (array) $request->input('email_fields', []),
            $uploadedFiles
        );

        if (isset($validated['error'])) {
            return response()->json([
                'status' => 0,
                'message' => $validated['error'],
            ], 422);
        }

        $validatedFields = $validated['fields'];
        $validatedEmailFields = $validated['email_fields'];

        $submissionSetting = json_decode($widgetSetting->submission_setting, true) ?: [];

        // Merge defaults
        $defaultSubmissionSetting = get_default_submission_setting();
        $submissionSetting = shortcode_atts($defaultSubmissionSetting, $submissionSetting);

        $saveToDatabase = $submissionSetting['saveToDatabase'] ?? true;
        $sendEmail = $submissionSetting['sendEmail'] ?? false;

        if ($saveToDatabase) {
            $duplicate = $this->findDuplicateUniqueEmail($widget, $validatedFields);
            if ($duplicate) {
                return response()->json([
                    'status' => 0,
                    'error_type' => 'unique_email',
                    'field_id' => $duplicate['field_id'],
                    'message' => $duplicate['message'],
                ], 409);
            }
        }

        if (! empty($uploadedFiles)) {
            [$validatedFields, $validatedEmailFields] = $this->storeUploadedSubmissionFiles(
                $widget,
                $widgetSetting,
                $uploadedFiles,
                $validatedFields,
                $validatedEmailFields,
                $request
            );
        }

        $submission = null;
        if ($saveToDatabase) {
            $submission = Submission::create([
                'fields' => $validatedFields,
                'page_url' => $pageUrl,
                'widget_id' => $widget->id,
                'ip_address' => $request->ip(),
                'is_from_mobile' => (bool) $isMobile,
            ]);
        }

        if ($sendEmail) {
            $userData = AdminUser::find($widget->created_by);
            $storeIdentifier = $userData ? $userData->identifier : null;

            $sendTo = ! empty($submissionSetting['emailSettings']['sendToEmail'])
                ? $submissionSetting['emailSettings']['sendToEmail']
                : ($userData->email ?? null);

            if ($sendTo) {
                $emails = array_values(array_filter(
                    array_map('trim', explode(',', (string) $sendTo)),
                    fn ($email) => filter_var($email, FILTER_VALIDATE_EMAIL) !== false
                ));
                if (! empty($emails)) {
                    try {
                        Mail::to($emails)->send(new LeadMailTemplate(
                            $submissionSetting['emailSettings'],
                            $validatedEmailFields,
                            $pageUrl,
                            $storeIdentifier,
                            $validatedFields
                        ));
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::error('Lead notification email failed', [
                            'widget_id' => $widget->unique_id,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
            }
        }

        return response()->json([
            'status' => 1,
            'message' => $saveToDatabase ? 'Submission saved successfully' : 'Submission processed successfully',
            'data' => $submission,
        ], 200);
    }

    /**
     * Validates submitted form_fields and email_fields against the widget's saved field schema.
     *
     * @param  array<int, mixed>  $submittedFields
     * @param  array<int, mixed>  $submittedEmailFields
     * @return array{error: string}|array{fields: array<int, array<string, mixed>>, email_fields: array<int, array<string, mixed>>}
     */
    private function validateSubmissionFields(WidgetSetting $widgetSetting, array $submittedFields, array $submittedEmailFields, array $uploadedFiles = []): array
    {
        $fieldConfig = json_decode((string) $widgetSetting->form_field_setting, true) ?: [];
        $configuredFields = (array) ($fieldConfig['fields'] ?? []);

        // Build expected field rules (expanding split Name fields into First / Last Name)
        $expectedFields = [];
        foreach ($configuredFields as $field) {
            if (! is_array($field)) {
                continue;
            }
            $type = strtolower((string) ($field['type'] ?? 'text'));
            if ($type === 'hidden') {
                continue;
            }
            if ($type === 'name' && ($field['nameFormat'] ?? '') === 'split') {
                $firstLabel = (string) ($field['firstNameLabel'] ?: 'First Name');
                $lastLabel = (string) ($field['lastNameLabel'] ?: 'Last Name');
                $expectedFields[$firstLabel] = [
                    'type' => 'text',
                    'required' => ! empty($field['firstNameRequired']),
                    'requiredMessage' => $field['requiredMessage'] ?? 'This field is required',
                    'maxLength' => (int) ($field['maxLength'] ?? 0),
                    'options' => [],
                ];
                $expectedFields[$lastLabel] = [
                    'type' => 'text',
                    'required' => ! empty($field['lastNameRequired']),
                    'requiredMessage' => $field['requiredMessage'] ?? 'This field is required',
                    'maxLength' => (int) ($field['maxLength'] ?? 0),
                    'options' => [],
                ];
                continue;
            }

            $label = (string) ($field['label'] ?? '');
            if ($label === '') {
                continue;
            }

            $allowedOptions = [];
            foreach ((array) ($field['options'] ?? []) as $opt) {
                if (is_array($opt)) {
                    if (isset($opt['value'])) {
                        $allowedOptions[] = (string) $opt['value'];
                    }
                    if (isset($opt['label'])) {
                        $allowedOptions[] = (string) $opt['label'];
                    }
                } elseif (is_scalar($opt)) {
                    $allowedOptions[] = (string) $opt;
                }
            }

            $expectedFields[$label] = [
                'id' => (string) ($field['id'] ?? ''),
                'type' => $type,
                'required' => (int) ($field['required'] ?? 0) === 1,
                'requiredMessage' => $field['requiredMessage'] ?? 'This field is required',
                'emailErrorMessage' => $field['emailErrorMessage'] ?? 'This field must contain a valid email',
                'maxLength' => (int) ($field['maxLength'] ?? 0),
                'options' => $allowedOptions,
            ];
        }

        // Map and validate submitted fields against expected schema
        $submittedByName = [];
        $validatedFields = [];
        foreach ($submittedFields as $item) {
            if (! is_array($item) || ! is_string($item['field_name'] ?? null)) {
                return ['error' => 'Invalid submission field format'];
            }

            $name = $item['field_name'];
            if (! array_key_exists($name, $expectedFields)) {
                return ['error' => "Unknown field: {$name}"];
            }

            $value = $item['value'] ?? '';
            if (! is_scalar($value) && ! is_array($value) && $value !== null) {
                return ['error' => "Invalid value for field: {$name}"];
            }

            $submittedByName[$name] = $value;
            $validatedFields[] = [
                'field_name' => $name,
                'value' => $value,
            ];
        }

        foreach ($expectedFields as $label => $rule) {
            $value = $submittedByName[$label] ?? '';
            $isMulti = in_array($rule['type'], ['checkboxes', 'multiselect'], true);

            if ($isMulti) {
                $items = is_array($value) ? $value : ($value !== '' ? [$value] : []);
                if ($rule['required'] && empty($items)) {
                    return ['error' => (string) $rule['requiredMessage']];
                }
                foreach ($items as $selected) {
                    if (! is_scalar($selected)) {
                        return ['error' => "Invalid option selected for {$label}"];
                    }
                    if (! empty($rule['options']) && ! in_array((string) $selected, $rule['options'], true)) {
                        return ['error' => "Invalid option selected for {$label}"];
                    }
                }
                continue;
            }

            if ($rule['type'] === 'fileupload') {
                $fieldId = (string) ($rule['id'] ?? '');
                $uploadedFile = $uploadedFiles[$fieldId] ?? null;
                $hasUploadedFile = $uploadedFile instanceof \Illuminate\Http\UploadedFile && $uploadedFile->isValid();

                if ($rule['required'] && ! $hasUploadedFile) {
                    return ['error' => (string) $rule['requiredMessage']];
                }

                if (! $hasUploadedFile && trim((string) (is_scalar($value) ? $value : '')) !== '') {
                    return ['error' => "Please upload a valid file for {$label}"];
                }

                continue;
            }

            if (is_array($value)) {
                return ['error' => "Invalid value format for {$label}"];
            }

            $strVal = trim((string) $value);
            if ($rule['required'] && $strVal === '') {
                return ['error' => (string) $rule['requiredMessage']];
            }

            if ($strVal === '') {
                continue;
            }

            if ($rule['maxLength'] > 0 && mb_strlen($strVal) > $rule['maxLength']) {
                return ['error' => "{$label} exceeds maximum length"];
            }

            if ($rule['type'] === 'email' && ! filter_var($strVal, FILTER_VALIDATE_EMAIL)) {
                return ['error' => (string) $rule['emailErrorMessage']];
            }

            if ($rule['type'] === 'number' && ! is_numeric($strVal)) {
                return ['error' => 'Please enter a valid number'];
            }

            if ($rule['type'] === 'phone') {
                $digits = preg_replace('/\D/', '', $strVal);
                if (! preg_match('/^[+]?[\d\s\-()]{7,20}$/', $strVal) || strlen($digits) < 7 || strlen($digits) > 15) {
                    return ['error' => 'Please enter a valid phone number'];
                }
            }

            if ($rule['type'] === 'url' && ! preg_match('/^(https?:\/\/)?([a-z0-9]([a-z0-9\-]*[a-z0-9])?\.)+[a-z]{2,}(:\d+)?(\/[^\s]*)?$/i', $strVal)) {
                return ['error' => 'Please enter a valid URL'];
            }

            if (in_array($rule['type'], ['dropdown', 'radio'], true) && ! empty($rule['options']) && ! in_array($strVal, $rule['options'], true)) {
                return ['error' => "Invalid option selected for {$label}"];
            }
        }

        // Only allow email_fields that correspond to validated submitted fields
        $validatedEmailFields = [];
        foreach ($submittedEmailFields as $item) {
            if (! is_array($item) || ! is_string($item['field_name'] ?? null)) {
                continue;
            }
            $name = $item['field_name'];
            if (array_key_exists($name, $submittedByName)) {
                $validatedEmailFields[] = [
                    'field_name' => $name,
                    'value' => $submittedByName[$name],
                ];
            }
        }

        return [
            'fields' => $validatedFields,
            'email_fields' => $validatedEmailFields,
        ];
    }

    /**
     * Stores validated submission files outside public/ and replaces field values with signed URLs.
     *
     * @param  array<string, mixed>  $uploadedFiles
     * @param  array<int, array<string, mixed>>  $validatedFields
     * @param  array<int, array<string, mixed>>  $validatedEmailFields
     * @return array{0: array<int, array<string, mixed>>, 1: array<int, array<string, mixed>>}
     */
    private function storeUploadedSubmissionFiles(
        Widget $widget,
        WidgetSetting $widgetSetting,
        array $uploadedFiles,
        array $validatedFields,
        array $validatedEmailFields,
        Request $request
    ): array {
        $fieldConfig = json_decode((string) $widgetSetting->form_field_setting, true) ?: [];
        $allowedExtensions = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'zip'];
        $baseUrl = rtrim((string) (config('services.shopify.image_url') ?: config('app.url') ?: $request->getSchemeAndHttpHost()), '/');

        $urlByLabel = [];
        foreach ((array) ($fieldConfig['fields'] ?? []) as $field) {
            if (! is_array($field) || strtolower((string) ($field['type'] ?? '')) !== 'fileupload') {
                continue;
            }

            $fieldId = (string) ($field['id'] ?? '');
            $label = (string) ($field['label'] ?? '');
            if ($fieldId === '' || $label === '') {
                continue;
            }

            $file = $uploadedFiles[$fieldId] ?? null;
            if (! ($file instanceof \Illuminate\Http\UploadedFile) || ! $file->isValid()) {
                continue;
            }

            $clientExt = strtolower((string) $file->getClientOriginalExtension());
            $guessedExt = strtolower((string) ($file->guessExtension() ?: ''));
            $ext = in_array($clientExt, $allowedExtensions, true)
                ? $clientExt
                : (in_array($guessedExt, $allowedExtensions, true) ? $guessedExt : '');
            if ($ext === '') {
                continue;
            }

            $folderPath = storage_path('app/submission_files/'.$widget->unique_id);
            if (! is_dir($folderPath)) {
                mkdir($folderPath, 0755, true);
            }

            $storedFilename = Str::uuid().'.'.$ext;
            $file->move($folderPath, $storedFilename);

            $safeOriginalName = preg_replace('/[^a-zA-Z0-9._-]/', '_', basename((string) $file->getClientOriginalName())) ?: $storedFilename;
            $relativeUrl = URL::signedRoute('submission.file', [
                'widget' => $widget->unique_id,
                'file' => $storedFilename,
                'name' => $safeOriginalName,
            ], null, false);

            $urlByLabel[$label] = $baseUrl.$relativeUrl;
        }

        if (empty($urlByLabel)) {
            return [$validatedFields, $validatedEmailFields];
        }

        foreach ($validatedFields as &$item) {
            $name = $item['field_name'] ?? null;
            if (is_string($name) && isset($urlByLabel[$name])) {
                $item['value'] = $urlByLabel[$name];
            }
        }
        unset($item);

        foreach ($validatedEmailFields as &$item) {
            $name = $item['field_name'] ?? null;
            if (is_string($name) && isset($urlByLabel[$name])) {
                $item['value'] = $urlByLabel[$name];
            }
        }
        unset($item);

        return [$validatedFields, $validatedEmailFields];
    }

    /**
     * Serves an uploaded submission file after verifying the relative signed URL.
     */
    public function download_submission_file(Request $request)
    {
        if (! $request->hasValidRelativeSignature()) {
            abort(403, 'Invalid file signature');
        }

        $widgetId = (string) $request->query('widget', '');
        $fileName = (string) $request->query('file', '');
        $downloadName = (string) $request->query('name', $fileName);

        if (preg_match('/^[a-f0-9\-]{36}$/i', $widgetId) !== 1 || preg_match('/^[a-f0-9\-]{36}\.[a-z0-9]{2,5}$/i', $fileName) !== 1) {
            abort(404);
        }

        $path = storage_path("app/submission_files/{$widgetId}/{$fileName}");
        if (! is_file($path)) {
            abort(404);
        }

        $safeDownloadName = preg_replace('/[^a-zA-Z0-9._-]/', '_', basename($downloadName)) ?: $fileName;

        return response()->download($path, $safeDownloadName, [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * For email fields configured with "unique email", reports whether this widget already holds a
     * submission with the same address.
     *
     * @param  array<int, mixed>  $formFields
     * @return array{field_id: string, message: string}|null
     */
    private function findDuplicateUniqueEmail(Widget $widget, array $formFields): ?array
    {
        $setting = WidgetSetting::where('widget_id', $widget->unique_id)->first();
        $config = $setting ? (json_decode((string) $setting->form_field_setting, true) ?: []) : [];

        foreach (($config['fields'] ?? []) as $field) {
            if (($field['type'] ?? null) !== 'email' || (int) ($field['uniqueEmail'] ?? 0) !== 1) {
                continue;
            }

            $label = (string) ($field['label'] ?? '');
            $email = '';
            foreach ($formFields as $submitted) {
                if (is_array($submitted) && ($submitted['field_name'] ?? null) === $label && is_string($submitted['value'] ?? null)) {
                    $email = strtolower(trim($submitted['value']));
                    break;
                }
            }
            if ($email === '') {
                continue;
            }

            $needle = '%'.addcslashes(trim((string) json_encode($email), '"'), '%_\\').'%';
            $candidates = Submission::where('widget_id', $widget->id)->where('fields', 'like', $needle)->limit(200)->get();

            foreach ($candidates as $candidate) {
                foreach ((array) $candidate->fields as $stored) {
                    if (is_array($stored) && ($stored['field_name'] ?? null) === $label
                        && is_string($stored['value'] ?? null) && strtolower(trim($stored['value'])) === $email) {
                        return [
                            'field_id' => (string) ($field['id'] ?? ''),
                            'message' => (string) ($field['uniqueEmailErrorMessage'] ?: 'This email address is already registered'),
                        ];
                    }
                }
            }
        }

        return null;
    }

    /**
     * Counts a unique visitor for a shop. The count is decided server-side (never taken from the
     * request) and a given IP is counted at most once per window, so the quota can't be inflated.
     */
    public function update_visitors(Request $request)
    {
        $response = array(
            'status' => 0,
            'message' => '',
        );

        $shopData = $this->findShop($request);
        if (empty($shopData)) {
            return response()->json($response, 404);
        }

        $planData = Plan::where('id', $shopData->plan_id)->first();
        if ($planData && $shopData->visitors > $planData->visitors) {
            $updateVisitor = AdminUser::find($shopData->id);
            $updateVisitor->max_visitors_at = date('Y-m-d H:i:s');
            $updateVisitor->updated_at = date('Y-m-d H:i:s');
            $updateVisitor->update();
            $response['status'] = 1;
            $response['message'] = "You have to upgrade your plan";
        } else {
            if (Cache::add('visitor:'.$shopData->id.':'.$request->ip(), 1, now()->addMinutes(30))) {
                AdminUser::where('id', $shopData->id)->update([
                    'visitors' => DB::raw('visitors + 1'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
            }
            $response['status'] = 1;
            $response['message'] = "Visitors updated successfully";
        }

        return response()->json($response);
    }

    public function view_widget(Request $request)
    {
        return $this->trackWidgetEvent($request, 'view');
    }

    public function click_widget(Request $request)
    {
        return $this->trackWidgetEvent($request, 'click');
    }

    private function findShop(Request $request): ?AdminUser
    {
        $shopUrl = $request->input('shop_url');
        if (! is_string($shopUrl) || $shopUrl === '') {
            return null;
        }

        return AdminUser::where('identifier', $shopUrl)->orWhere('shop_url', $shopUrl)->first();
    }

    /**
     * Records one view or click for a widget, counted once per IP per widget per window.
     */
    private function trackWidgetEvent(Request $request, string $event): JsonResponse
    {
        $response = array(
            'status' => 0,
            'message' => '',
        );

        if (! is_string($request->widget_id) || trim($request->widget_id) === '') {
            $response['message'] = 'Valid widget ID is required';

            return response()->json($response, 422);
        }

        if (! is_string($request->widget_id) || trim($request->widget_id) === '') {
            $response['message'] = 'Valid widget ID is required';

            return response()->json($response, 422);
        }

        $shopData = $this->findShop($request);
        $widget = Widget::where('unique_id', $request->widget_id)->first();

        if (empty($shopData) || empty($widget) || $widget->user_id != $shopData->id) {
            $response['message'] = 'Widget or shop not found';

            return response()->json($response, 404);
        }

        $device = $request->view == 1 ? 'mobile' : 'desktop';
        $column = $device.'_'.$event;

        $cacheKey = 'widget_'.$event.':'.$widget->id.':'.$device.':'.$request->ip();
        if (! Cache::add($cacheKey, 1, now()->addMinutes(5))) {
            $response['status'] = 1;
            $response['message'] = ucfirst($event).'s updated successfully';

            return response()->json($response);
        }

        $widgetData = WidgetView::where('widget_id', $widget->id)->whereDate('created_date', Carbon::today())->first();
        if (empty($widgetData)) {
            $widgetData = new WidgetView;
            $widgetData->widget_id = $widget->id;
            $widgetData->created_date = date('Y-m-d H:i:s');
            $widgetData->{$column} = 1;
            $widgetData->save();
        } else {
            $widgetData->{$column} = $widgetData->{$column} + 1;
            $widgetData->created_date = date('Y-m-d H:i:s');
            $widgetData->update();
        }

        $response['status'] = 1;
        $response['message'] = ucfirst($event).'s updated successfully';

        return response()->json($response);
    }

}
