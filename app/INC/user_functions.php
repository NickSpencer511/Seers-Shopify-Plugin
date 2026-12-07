<?php
namespace App\INC;

use App\INC\common_function;
use Carbon\Carbon;
use Str;
use DateTime;
use Illuminate\Support\Facades\Log;

class User_functions extends common_function {

    /**
     * the function "__construct()" automatically starts whenever an object of this class is created,
     */
    public function __construct($shop = '') {
        /* call parent's (common_function) constructor */
        parent::__construct($shop);
    }

    /* When undefined method call that time this function will run */

    public function __call($method, $args) {
        return true;
    }

    public function remove_code($storeuserid = 0, $curshop = '') {

        $store_user_id = $this->store_user_id;

        if($storeuserid) {
            $store_user_id = $storeuserid;
        }

        $response = array('result' => 'fail', 'msg' => 'Something went wrong');
        if (isset($store_user_id) && is_numeric($store_user_id) && $store_user_id > 0) {
            //by Shoaib actually in Post data_key is not coming then I will get the data_key from database of this current user
            $datakey = ((!empty($_POST['data_key'])) ? $_POST['data_key'] : "" );
            $token = '';
            $shop = '';


            if (empty($datakey)) {
                $selected_field = 'data_key, token, shop';
                $where = array('store_user_id' => $store_user_id);
                $user_store_rs = $this->select_row(config('app.table_user_stores'), $selected_field, $where);

                $user_store = (count($user_store_rs) > 0 && !empty($user_store_rs[0]->shop)) ? (array) $user_store_rs[0] : ((!$user_store_rs->isEmpty()) ? (array) $user_store_rs[0] : [] ) ;


                if (!empty($user_store)) {
                    $datakey = $user_store['data_key'];
                    $token = $user_store['token'];
                    $shop = $user_store['shop'];
                }
            }


            //$script = '<script data-key="' . $datakey . '" data-name="CookieXray" src="https://cmp.seersco.com/script/cb.js" type="text/javascript"></script>';
            //fix by Shoaib for scripts added in old way start
            // $script = '<script(.*?)src="http://127.0.0.1:2000/script/cb.js"(.*?)>(.*?)</script>';
            $script = '<script(.*?)src="https://cmp.seersco.com/script/cb.js"(.*?)>(.*?)</script>';
            $script2 = '<script(.*?)src="https://seersco.com/script/cb.js"(.*?)>(.*?)</script>';

            $themes = $this->prepare_api_condition(array('themes'), array('role' => 'main'), 'GET', '0', '', $curshop);
            if (!empty($themes['body']['themes'])) {

            $theme_id = $themes['body']['themes'][0]['id'];

            $url_param_arr = array('asset' => array('key' => 'layout/theme.liquid'));
                $theme_responce = $this->prepare_api_condition(array('themes', $theme_id, 'assets'), $url_param_arr, 'GET', '0', '', $curshop);
            $theme_value = $theme_responce['body']['asset']['value'];

                //$html = str_replace($script, "", $theme_value);
                $html = preg_replace('#'. $script . '#is', '', $theme_value);
                $html = preg_replace('#'. $script2 . '#is', '', $html);
            $url_param_arr = array('asset' => array('key' => 'layout/theme.liquid', 'value' => $html));
                $theme_update = $this->prepare_api_condition(array('themes', $theme_id, 'assets'), $url_param_arr, 'PUT', '0', '', $curshop);

            }
            // old way fix end.

            // ----- new way remove tags start ---------
            $arrsrc = ['script/cb.js', 'https://localhost/private-apps/script/cbattributes-localhost.js?key=' . $datakey . '&name=CookieXray', 'https://seers-application-assets.s3.amazonaws.com/scripts/cbattributes.js?key=' . $datakey . '&name=CookieXray'];
            $cbattrjspath = 'https://seers-application-assets.s3.amazonaws.com/scripts/cbattributes.js';

            if ($_SERVER['SERVER_NAME'] == 'localhost')
                $cbattrjspath = 'https://localhost/private-apps/script/cbattributes-localhost.js';


            //get all avialable tags
            $allscriptags = $this->prepare_api_condition(array('script_tags'), array(), 'GET', '0', $token, $shop);

            //print_r($allscriptags);

            if(!empty($allscriptags['body']) && !empty($allscriptags['body']['script_tags'])) {

                foreach ($allscriptags['body']['script_tags'] as $thescript) {

                    if (stripos($thescript['src'], $arrsrc[0]) !== false) {
                        $scriptdel = $this->prepare_api_condition(
                            array('script_tags', $thescript['id']), array(), 'DELETE', '0', $token, $shop
                        );
                    } else if (stripos($thescript['src'], 'cdn.seersco.com/banners/') !== false) {
                        // Remove old cdn banner script tags
                        $scriptdel = $this->prepare_api_condition(
                            array('script_tags', $thescript['id']), array(), 'DELETE', '0', $token, $shop
                        );
                    } else if (stripos($thescript['src'], $cbattrjspath) !== false
                            && strcasecmp($thescript['src'], $arrsrc[1]) !== 0) {
                        $scriptdel = $this->prepare_api_condition(
                            array('script_tags', $thescript['id']), array(), 'DELETE', '0', $token, $shop
                        );
                    } else if (stripos($thescript['src'], $arrsrc[2]) !== false) {
                        $scriptdel = $this->prepare_api_condition(
                            array('script_tags', $thescript['id']), array(), 'DELETE', '0', $token, $shop
                        );
                    }

                    // if (stripos($thescript['src'], $arrsrc[0]) !== false) {
                    //     //remove the script
                    //     $scriptdel = $this->prepare_api_condition(array('script_tags', $thescript['id']), array(), 'DELETE', '0', $token, $shop);
                    // }else if (stripos($thescript['src'], $arrsrc[0]) !== false) {
                    //     //remove the script
                    //     $scriptdel = $this->prepare_api_condition(array('script_tags', $thescript['id']), array(), 'DELETE', '0', $token, $shop);
                    // } else if (stripos($thescript['src'], $cbattrjspath) !== false && strcasecmp($thescript['src'], $arrsrc[1]) !== 0) {
                    //     //remove the script
                    //     $scriptdel = $this->prepare_api_condition(array('script_tags', $thescript['id']), array(), 'DELETE', '0', $token, $shop);
                    // } else if (stripos($thescript['src'], $arrsrc[2]) !== false) {
                    //     //remove the script
                    //     $scriptdel = $this->prepare_api_condition(array('script_tags', $thescript['id']), array(), 'DELETE', '0', $token, $shop);
                    // }
                }


            }
            // ----- new way remove tags end ---------


            $response = array('result' => 'success', 'msg' => 'Code Remove successfully.');
        }
        return $response;
    }

    public function change_appStatus(){

        $shop = isset($_POST['shop']) ? $_POST['shop'] : $_GET['shop'];
        $cf_obj = new common_function($shop);
        $store_user_id = $this->store_user_id;
        $data_status = $_POST['data_status'];
        $user_domain   = $_POST['user_name'];
        $user_email    = $_POST['user_email'];

        $user_key      = $_POST['data_key'];
        //live cdn script baseurl
        $scriptbaseurl = "https://cdn.seersco.com/";

        if($data_status=='true')
        {
            $data_status =  '1';
        }else{
            $data_status =  '0';
        }


        $selected_field = '*';
        $where = array('shop' => $shop,'store_user_id' => $store_user_id);
        $is_store_exist_rs = $cf_obj->select_row(config('app.table_user_stores'), $selected_field, $where);

        $is_store_exist = (count($is_store_exist_rs) > 0 && !empty($is_store_exist_rs[0]->email)) ? (array) $is_store_exist_rs[0] : ((!$is_store_exist_rs->isEmpty()) ? (array) $is_store_exist_rs[0] : [] ) ;

        $already_toggle_status = $is_store_exist['toggle_status'];
        $domain = $is_store_exist['domain'];
        $email  = $is_store_exist['email'];
        $token  = $is_store_exist['token'];
        $shop   = $is_store_exist['shop'];
        if(!empty($is_store_exist)){
            // SEND API CALL
            $data = array(
                'domain' => $domain,
                'user_domain' => $domain,
                'email' => $email,
                'user_email' => $email,
                // 'secret' => '$2y$10$9ygTfodVBVM0XVCdyzEUK.0FIuLnJT0D42sIE6dIu9r/KY3XaXXyS',
                'secret' => $this->apisecrekkey,
                'platform' => 'shopify',
                'status'=>$data_status,
            );

    //         /******* Curl call start *****/
            $curl = curl_init();

            curl_setopt_array($curl, array(
                //CURLOPT_URL => "https://seersco.com/api/banner-settings",
                CURLOPT_HTTPHEADER => self::seers_cmp_headers($shop),
                CURLOPT_URL => $this->apibaseurl . "banner-settings",
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_ENCODING => "",
                CURLOPT_MAXREDIRS => 10,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
                CURLOPT_CUSTOMREQUEST => "POST",
                CURLOPT_POSTFIELDS => $data
            ));

            $response = curl_exec($curl);
            $error_number = curl_errno($curl);
            $error_message = curl_error($curl);
            curl_close($curl);

            $result =  json_decode($response, TRUE);

            //var_dump($result);
            //exit;
            //by Shoaib in reponse there is no element of banner_enable
            // {"key":"$2y$10$ZtDil0sCM95w..QVVdqOielWh7YRbySFOPDgzR.K4iukb5I7ewF4G","status":0,"message":"success"}

          //$banner_status = $result['banner_enable'];
          $banner_status = ((!empty($result['banner_enable'])) ? $result['banner_enable'] : ((isset($result['status'])) ? $result['status'] : $already_toggle_status ) );

          if(!empty($result['key'])){
                $user_key = $result['key'];
           }else{
                $user_key = "";
           }

           if(!empty($result['cdnbaseurl']))
            $scriptbaseurl = $result['cdnbaseurl'];

            //$banner_status = '1';
           $jsonresponse = array('result' => 'fail', 'msg' => 'Something went wrong');

            if($banner_status=='1'){
                $jsonresponse = array('result' => 'success', 'key'=>$user_key, 'msg' => "<p><span class ='banner-tick'></span>Banner is enabled on your store. <br> <span style='margin-left:18px;'></span>Please refresh your store home page to see the effect.</p>");
                // $this->snippest_insert($shop, $token, $domain, $email);
                $this->activate_app_embed($shop, $token, $domain, $email);
                $this->insertConsentTrackingScript($shop, $token);
                $this->remove_code();


          }else{
              $jsonresponse = array('result' => 'success', 'key'=>$user_key, 'msg' => 'Banner is disabled on your store');
                $this->deactivate_app_embed($shop, $token);
                $this->remove_code();
            }
            /** Update Banner Status */
            $this->updateToogelStatus($cf_obj, $shop, $banner_status,$user_domain,$user_email,$user_key);

            if (!empty($result['message']) && strcasecmp($result['message'], 'success') === 0 || $banner_status === '0' || $banner_status === 0)
            {
                return $jsonresponse;
            } else if (!empty($result['message'])) {
                $jsonresponse['errormsg'] = $result['message'];
                return $jsonresponse;
            } else if (!empty($result['errors'])) {
                $errormessages = "";
                if( !empty($result['errors']['email']) ) {
                    $errormessages = $result['errors']['email'][0];
                }

                //domain
                if( !empty($result['errors']['domain']) ) {
                    $errormessages = (($errormessages) ? "<br>" : "" ) + $result['errors']['domain'][0];
                }

                $jsonresponse['errormsg'] = $errormessages;
                return $jsonresponse;
            } else {
                return false;
            }
        } else {
            return false;
        }
    }

    /** The page shows its "Sign in to your Seers account" box for this answer (4-Dec-2026). */
    private function signin_required_response() {
        return [
            'status'  => 'signin_required',
            'email'   => $this->stored_seers_account()['email'],
            'message' => 'Please sign in to your Seers account to keep managing your cookie banner.',
        ];
    }

    /**
     * Ajax "sign_in_seers" (4-Dec-2026): after the security update each shop signs in once with the Seers account
     * saved for it. The password goes only to Seers (CMP links the shop) and is never stored here.
     */
    public function sign_in_seers() {
        $account = $this->stored_seers_account();
        $password = isset($_POST['seers_password']) ? (string) $_POST['seers_password'] : '';
        if ($account['shop'] === '' || $account['email'] === '') {
            return ['status' => 'error', 'message' => 'Store record not found.'];
        }
        if ($password === '') {
            return ['status' => 'error', 'message' => 'Please enter your Seers password.'];
        }

        $link = $this->link_seers_account($account['shop'], $account['email'], $password);
        if (empty($link['linked'])) {
            return ['status' => 'error', 'error' => $link['error'] ?? '', 'reset_url' => $link['reset_url'] ?? '', 'message' => $link['message']];
        }
        return ['status' => 'success', 'message' => 'Signed in. Loading your banner settings...'];
    }

    /**
     * Security (4-Dec-2026): link this shop to an existing Seers account by signing in with its Seers password
     * (CMP /api/v2/shopify-link-account). Returns ['linked' => bool, 'user_id', 'message', 'error', 'reset_url'].
     */
    private function link_seers_account($shop, $email, $password) {
        $curl = curl_init();
        curl_setopt_array($curl, array(
            CURLOPT_URL            => $this->apibaseurl . "shopify-link-account",
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_CUSTOMREQUEST  => "POST",
            CURLOPT_POSTFIELDS     => json_encode(['email' => $email, 'password' => $password]),
            CURLOPT_HTTPHEADER     => array_merge(self::seers_cmp_headers($shop), array(
                'Content-Type: application/json',
                'Accept: application/json',
            )),
        ));
        $response = curl_exec($curl);
        $err = curl_error($curl);
        curl_close($curl);

        if ($err || !is_string($response)) {
            return ['linked' => false, 'message' => 'Could not reach Seers. Please try again.'];
        }
        $body = json_decode($response, true);
        if (!is_array($body)) {
            return ['linked' => false, 'message' => 'Could not reach Seers. Please try again.'];
        }
        if (!empty($body['linked'])) {
            return ['linked' => true, 'user_id' => $body['user_id'] ?? '', 'message' => 'Linked'];
        }
        if (($body['error'] ?? '') === 'password_reset_required') {
            return ['linked' => false, 'error' => 'password_reset_required', 'reset_url' => $body['reset_url'] ?? '',
                'message' => 'For your security, please reset your Seers password, then try again.'];
        }
        return ['linked' => false, 'message' => $body['message'] ?? 'Email or password is incorrect.'];
    }

    /**
     * Security (4-Dec-2026): the Seers domain and email saved for this (verified) shop, with the same fallback the
     * page shows (user_domain / user_email, else domain / email). Calls to the Seers CMP use these, never values
     * sent by the browser, so a request cannot name someone else's Seers account.
     */
    private function stored_seers_account() {
        $store = is_array($this->current_store_obj) ? $this->current_store_obj : [];
        return [
            'shop'   => $store['shop'] ?? '',
            'domain' => !empty($store['user_domain']) ? $store['user_domain'] : ($store['domain'] ?? ''),
            'email'  => !empty($store['user_email']) ? $store['user_email'] : ($store['email'] ?? ''),
        ];
    }

    public function get_user_data() {
        $account = $this->stored_seers_account();
        $domain = $account['domain'] ?: null;
        $cf_obj = new common_function($domain);

        $shop = $account['shop'] ?: null;
        $email = $account['email'] ?: null;
        // Shopify token comes from our DB, never from the browser
        $token = $this->current_store_obj['token'] ?? null;

        if (!$domain || !$email || !$shop) {
            return [
                'status' => 'error',
                'message' => 'Domain, email, and shop fields are required.'
            ];
        }

        $data = array(
            'domain' => $domain,
            'email' => $email,
            // 'secret' => '$2y$10$9ygTfodVBVM0XVCdyzEUK.0FIuLnJT0D42sIE6dIu9r/KY3XaXXyS',
            'secret' => $this->apisecrekkey,
            'lang' => 'en_US',
            'platform' => 'shopify',
            'token' => 'shopify-app' // CMP only checks this is not empty; never send the shop's Shopify admin token (4-Dec-2026)
        );

        $referer_url = "https://" . $domain;

        $curl = curl_init();
        curl_setopt_array($curl, array(
            CURLOPT_URL => $this->apibaseurl . "get-shopify-banner-settings",
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_ENCODING => "",
            CURLOPT_MAXREDIRS => 10,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_CUSTOMREQUEST => "POST",
            CURLOPT_POSTFIELDS => json_encode($data),
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => array_merge(self::seers_cmp_headers($shop), array(
                'Content-Type: application/json',
                'Accept: application/json',
                'Referer: ' . $referer_url
            )),
        ));

        $response = curl_exec($curl);
        $err = curl_error($curl);
        curl_close($curl);

        if ($err) {
            return [
                'status' => 'error',
                'message' => 'cURL Error: ' . $err
            ];
        }

        $api_response = json_decode($response, true);
        if (is_array($api_response) && ($api_response['error'] ?? '') === 'shop_not_linked') {
            return $this->signin_required_response();
        }

        if (json_last_error() === JSON_ERROR_NONE) {
            return [
                'status' => 'success',
                'message' => 'Changes Saved Successfully',
                'data' => $api_response
            ];
        } else {
            return [
                'status' => 'error',
                'message' => 'Invalid JSON response from API',
                'raw_response' => $response
            ];
        }
    }

    public function update_user_data() {
        // Security (4-Dec-2026): shop / domain / email from the verified store record, not the browser. The banner
        // data still names a dialogue id; CMP only accepts it if it belongs to the account linked to this shop.
        $account = $this->stored_seers_account();
        $domain = $account['domain'] ?: null;
        $cf_obj = new common_function($domain);

        $shop = $account['shop'] ?: null;
        $email = $account['email'] ?: null;
        $data = isset($_POST['data']) ? $_POST['data'] : null;
        // Shopify token comes from our DB, never from the browser
        $token = $this->current_store_obj['token'] ?? null;
        $domain_id = $_POST['domain_id'] ?? '';
        $user_id = $_POST['user_id'] ?? '';

        $payload = [
            'data' => $data,
            'token' => 'shopify-app' // CMP only checks this is not empty; never send the shop's Shopify admin token (4-Dec-2026)
        ];


        $referer_url = "https://" . $domain;

        $curl = curl_init();
        curl_setopt_array($curl, array(
            CURLOPT_URL => $this->apibaseurl . "update-shopify-banner-settings",
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_ENCODING => "",
            CURLOPT_MAXREDIRS => 10,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_CUSTOMREQUEST => "POST",
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => array_merge(self::seers_cmp_headers($shop), array(
                'Content-Type: application/json',
                'Accept: application/json',
                'Referer: ' . $referer_url
            )),
        ));

        $response = curl_exec($curl);
        $err = curl_error($curl);
        curl_close($curl);

        if ($err) {
            return [
                'status' => 'error',
                'message' => 'cURL Error: ' . $err
            ];
        }


        $api_response = json_decode($response, true);
        if (is_array($api_response) && ($api_response['error'] ?? '') === 'shop_not_linked') {
            return $this->signin_required_response();
        }

        if (json_last_error() === JSON_ERROR_NONE) {
            $allscript = $cf_obj->activate_app_embed($shop, $token, $domain, $email);
            return [
                'status' => 'success',
                'message' => 'Changes Saved Successfully',
                'data' => $api_response,
                'shop' => $shop,
                'allscript' => $allscript,
            ];
        } else {
            return [
                'status' => 'error',
                'message' => 'Invalid JSON response from API',
                'raw_response' => $response
            ];
        }
    }

   public function update_store_data() {
    $shop         = isset($_POST['shop']) ? $_POST['shop'] : '';
    $new_domain   = isset($_POST['new_domain']) ? trim($_POST['new_domain']) : '';
    $new_data_key = isset($_POST['new_data_key']) ? trim($_POST['new_data_key']) : '';
    $new_email    = isset($_POST['new_email']) ? trim($_POST['new_email']) : '';

    if (!$shop || !$new_domain || !$new_data_key || !$new_email) {
        return [
            'status'  => 'error',
            'message' => 'Shop, domain, email, and data key are required.'
        ];
    }

    $cf_obj = new common_function($shop);

    // Single DB fetch
    $where       = ['shop' => $shop, 'store_user_id' => $this->store_user_id];
    $existing_rs = $cf_obj->select_row(config('app.table_user_stores'), '*', $where);
    $existing    = (count($existing_rs) > 0 && !empty($existing_rs[0]->shop))
                    ? (array) $existing_rs[0]
                    : ((!$existing_rs->isEmpty()) ? (array) $existing_rs[0] : []);

    if (empty($existing)) {
        return ['status' => 'error', 'message' => 'Store record not found.'];
    }

    $token = $existing['token'] ?? '';

    // Step 1 — Validate new_data_key against cmp-vapor API
    $payload = [
        'key'         => $new_data_key,
        'domain_name' => $new_domain,
    ];

    $curl = curl_init();
    curl_setopt_array($curl, [
        CURLOPT_URL            => config('app.cmp_vapor_api_url') . 'cookieXray-get-domain-by-key',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING       => '',
        CURLOPT_MAXREDIRS      => 10,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION   => CURL_HTTP_VERSION_1_1,
        CURLOPT_CUSTOMREQUEST  => 'POST',
        CURLOPT_POSTFIELDS     => json_encode($payload),
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Accept: application/json',
        ],
    ]);

    $response = curl_exec($curl);
    $err      = curl_error($curl);
    curl_close($curl);

    if ($err) {
        return ['status' => 'error', 'message' => 'Could not validate Domain Group ID. Please try again.'];
    }

    $result = json_decode($response, true);

    if (empty($result['success']) || $result['success'] !== true) {
        return ['status' => 'error', 'message' => 'Invalid Domain Group ID. Please check and try again.'];
    }

    // Step 2 — Extract values from cmp-vapor response
    $new_user_id   = $result['user_id']   ?? '';
    $new_domain_id = $result['domain_id'] ?? '';
    $scriptbaseurl = 'https://cdn.seersco.com/';

    // Step 2b — Security (4-Dec-2026): the Domain Group ID is public (it is in every page of the website), so it is
    // not proof that this merchant owns that Seers account. Sign in with the account's Seers password; CMP then
    // links this shop to that account. The password goes only to Seers and is never stored here.
    $seers_password = isset($_POST['seers_password']) ? (string) $_POST['seers_password'] : '';
    if ($seers_password === '') {
        return ['status' => 'error', 'message' => 'Please enter the password of your Seers account (' . $new_email . ').'];
    }
    $link = $this->link_seers_account($shop, $new_email, $seers_password);
    if (empty($link['linked'])) {
        return ['status' => 'error', 'error' => $link['error'] ?? '', 'reset_url' => $link['reset_url'] ?? '', 'message' => $link['message']];
    }
    if ((string) $link['user_id'] !== (string) $new_user_id) {
        return ['status' => 'error', 'message' => 'This Domain Group ID belongs to a different Seers account than the one you signed in with.'];
    }

    // Step 3 — Build cb_js_url
    if (!empty($new_user_id) && !empty($new_domain_id)) {
        $new_cb_js_url = $scriptbaseurl . 'banners/' . $new_user_id . '/' . $new_domain_id
            . '/cb.js?param=' . $new_data_key . '&name=CookieXray';
    } else {
        $new_cb_js_url = $scriptbaseurl . 'banners/default/default/cb.js?param='
            . $new_data_key . '&name=CookieXray';
    }

    // Step 4 — Update user_stores
    $update_data = [
        'domain'     => $new_domain,
        'email'      => $new_email,
        'data_key'   => $new_data_key,
        'domain_id'  => $new_domain_id,
        'user_id'    => $new_user_id,
        'cb_js_url'  => $new_cb_js_url,
        'updated_on' => date('Y-m-d H:i:s'),
    ];

    $cf_obj->update(config('app.table_user_stores'), $update_data, $where);

    // Step 5 — Check existing Script Tags to detect client type
    $allscriptags  = $cf_obj->prepare_api_condition(
        ['script_tags'], [], 'GET', '0', $token, $shop
    );

    $tags_body     = json_decode(json_encode($allscriptags['body']), true);
    $has_seers_tag = false;

    if (!empty($tags_body['script_tags'])) {
        foreach ($tags_body['script_tags'] as $thescript) {
            if (stripos($thescript['src'], 'cdn.seersco.com/banners/') !== false
                && stripos($thescript['src'], '/cb.js') !== false) {

                // Delete old Script Tag
                $cf_obj->prepare_api_condition(
                    ['script_tags', $thescript['id']],
                    [], 'DELETE', '0', $token, $shop
                );
                $has_seers_tag = true;

                Log::info('update_store_data - deleted old script tag: ' . $thescript['src']);
            }
        }
    }

    // Step 6 — Handle based on client type
    if ($has_seers_tag) {

        // EXISTING SCRIPT TAG CLIENT
        // Recreate Script Tag with new URL
        Log::info('update_store_data - Script Tag client detected, creating new tag');

        $cf_obj->prepare_api_condition(
            ['script_tags'],
            [
                'script_tag' => [
                    'event'         => 'onload',
                    'src'           => $new_cb_js_url,
                    'display_scope' => 'online_store',
                ]
            ],
            'POST', '0', $token, $shop
        );

        Log::info('update_store_data - new script tag created: ' . $new_cb_js_url);

        // Also update metafields for future migration readiness
        $cf_obj->update_shop_metafields(
            $shop, $token, $new_data_key, $new_domain_id, $new_user_id, $new_cb_js_url
        );

        Log::info('update_store_data - Script Tag client completed successfully');

        return [
            'status'    => 'success',
            'message'   => 'Store data and script updated successfully.',
            'cb_js_url' => $new_cb_js_url,
        ];

    } else {

        // NEW THEME APP EXTENSION CLIENT
        // Update metafields only — no Script Tag needed
        Log::info('update_store_data - Theme App Extension client detected, updating metafields');

        $extension_update = $cf_obj->update_shop_metafields(
            $shop,
            $token,
            $new_data_key,
            $new_domain_id,
            $new_user_id,
            $new_cb_js_url
        );

        if ($extension_update['status'] !== 'success') {
            Log::error('update_store_data - Metafields update failed', $extension_update);
            return [
                'status'    => 'warning',
                'message'   => 'Store data updated but script update failed: ' . $extension_update['message'],
                'cb_js_url' => $new_cb_js_url,
            ];
        }

        Log::info('update_store_data - Theme App Extension client completed successfully');

        return [
            'status'    => 'success',
            'message'   => 'Store data and script updated successfully.',
            'cb_js_url' => $new_cb_js_url,
        ];
    }
}

    public function lookup_domain_by_key() {
        $new_data_key = isset($_POST['new_data_key']) ? trim($_POST['new_data_key']) : '';
        $shop         = isset($_POST['shop']) ? trim($_POST['shop']) : '';

        if (!$new_data_key || !$shop) {
            return [
                'status'  => 'error',
                'message' => 'Domain Group ID and shop are required.'
            ];
        }

        // Call cmp-vapor API to lookup domain by key
        $payload = [
            'key'         => $new_data_key,
            'domain_name' => $shop, // shop = domain name e.g. seers-staging-plugin-h.myshopify.com
        ];

        $curl = curl_init();
        curl_setopt_array($curl, [
            CURLOPT_URL            => config('app.cmp_vapor_api_url') . 'cookieXray-get-domain-by-key',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_ENCODING       => '',
            CURLOPT_MAXREDIRS      => 10,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTP_VERSION   => CURL_HTTP_VERSION_1_1,
            CURLOPT_CUSTOMREQUEST  => 'POST',
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Accept: application/json',
            ],
        ]);

        $response = curl_exec($curl);
        $err      = curl_error($curl);
        curl_close($curl);

        if ($err) {
            return [
                'status'  => 'error',
                'message' => 'cURL Error: ' . $err
            ];
        }

        $result = json_decode($response, true);

        if (json_last_error() !== JSON_ERROR_NONE || empty($result)) {
            return [
                'status'  => 'error',
                'message' => 'Invalid response from CMP API.'
            ];
        }

        if (!empty($result['success']) && $result['success'] === true) {
            return [
                'status'      => 'success',
                'domain_name' => $result['domain']['name']  ?? '',
                'user_email'  => $result['user_email']       ?? '',
                'user_id'     => $result['user_id']          ?? '',
                'domain_id'   => $result['domain_id']        ?? '',
            ];
        }

        return [
            'status'  => 'error',
            'message' => $result['message'] ?? 'Domain Group ID not found.'
        ];
    }

    public function updateToogelStatus($cf_obj, $shop, $banner_status,$user_domain,$user_email,$user_key){
        $shop_details = array(
            'status'=>'1',
            'updated_on'=>date('Y-m-d H:i:s'),
            'toggle_status'=>$banner_status,
            'domain'=>$user_domain,
            'email'=>$user_email,
            'data_key'=>$user_key
        );

        $where = array('shop' => $shop,'store_user_id' => $this->store_user_id);
        $last_id = $cf_obj->update(config('app.table_user_stores'), $shop_details, $where);
    }


    public function get_customize_redirect_url() {
        // Security (4-Dec-2026): this returns a dashboard link with the account's login token, so the account comes
        // only from the verified shop's saved record; domain / email / ids sent by the browser are ignored.
        $account = $this->stored_seers_account();
        $domain = $account['domain'];
        $email = $account['email'];
        $shop = $account['shop'];
        $domain_id = '';
        $user_id = '';
        $tab_name = $_POST['tab_name'] ?? '';
        $sub_tab_name = $_POST['sub_tab_name'] ?? '';

         Log::info('CMP API Response domain' , ['response' => $domain]);

        $response = [];
        if (!$domain || !$email || !$shop) {
            return ['status' => 'error', 'message' => 'Missing domain, email, or shop.'];
        }
        if (empty($domain_id) || empty($user_id)) {
            $cf = new \App\INC\common_function($shop);
            $response = $cf->get_data_key($domain, $email, $shop);
            // Never log the login token.
            Log::info('CMP API Response', ['response' => array_diff_key((array) $response, ['access_token' => 1])]);

            $domain_id = $response['domain_id'] ?? '';
            $user_id = $response['user_id'] ?? '';
            $access_token = $response['access_token'] ?? '';

            if ($domain_id && $user_id && $access_token) {
                $fields = [
                    'access_token' => '', // never store the Seers login token here (4-Dec-2026)
                    'domain_id' => $domain_id,
                    'user_id' => $user_id,
                ];
                $where = ['shop' => $shop];
                $last_id = $this->update(config('app.table_user_stores'), $fields, $where);
            }
        }
        if (is_array($response) && ($response['error'] ?? '') === 'shop_not_linked') {
            return $this->signin_required_response();
        }
        if (!empty($response['access_token']) && !empty($response['domain_id'])) {
            // $url = 'https://app.seersco.com/token/?access_token=' . urlencode($response['access_token']) . '&domain_id=' . urlencode($response['domain_id']);
            // $url = 'http://localhost:8080/token/?access_token=' . urlencode($response['access_token']) . '&domain_id=' . urlencode($response['domain_id']);
            $url = config('app.seers_cmp_dashboard_url', 'https://app.seersco.com')
                . '/token/?access_token=' . urlencode($response['access_token'])
                . '&domain_id=' . urlencode($response['domain_id'])
                . '&platform=shopify';
            if (!empty($tab_name)) {
                $url .= '&tab_name=' . urlencode($tab_name);
            }
            if (!empty($sub_tab_name)) {
                $url .= '&sub_tab_name=' . urlencode($sub_tab_name);
            }
            return ['status' => 'success', 'redirect_url' => $url];
        }
        // if (!empty($response['access_token']) && !empty($response['domain_id'])) {
        //     $url = 'http://localhost:8080/token/?access_token=' . urlencode($response['access_token']);
        //     return ['status' => 'success', 'redirect_url' => $url];
        // }

        error_log("CMP response: " . print_r(array_diff_key((array) $response, ['access_token' => 1]), true));

        return ['status' => 'error', 'message' => 'Invalid response from CMP API'];
    }

}
