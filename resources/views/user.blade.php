<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?php echo $sitename; ?> | <?php echo $shopvar; ?></title>

    <!-- CSS -->
    <link rel="stylesheet" media="screen" href="{{ secure_asset('css/polaris.css') }}" />
    <link rel="stylesheet" media="screen" href="{{ secure_asset('css/custom.css') }}" />

    <!-- Security (4-Dec-2026): Shopify App Bridge, current version from Shopify's own CDN. It must load first and
         gives the page a Shopify-signed session token, which the server checks on every ajax_actions call. -->
    <meta name="shopify-api-key" content="{{ $SHOPIFY_API_KEY }}" />
    <script src="https://cdn.shopify.com/shopifycloud/app-bridge.js"></script>

    <!-- Js -->
    <script type="text/javascript">
        var shop = '<?php echo $shopvar; ?>';
        var siteapiactionurl = '<?php echo url('api/ajax_actions'); ?>';
        var mode = '<?php echo $MODE; ?>';
    </script>
    <script type="text/javascript" src="{{ secure_asset('js/jquery-2.1.1.min.js') }}"></script>
    <script type="text/javascript">
        // Security (4-Dec-2026): every call to ajax_actions carries Shopify's session token (Authorization: Bearer).
        // All existing $.ajax calls keep working unchanged; their success / error / complete callbacks still run.
        // The page loads a second jQuery later (components/visuals: jquery-3.6.0), which replaces this one, so this is
        // a function that is applied again right after that script (8-Dec-2026). Applying it twice is harmless.
        window.seersAddSessionToken = function ($) {
            if (!$ || typeof $.ajax !== 'function' || $.ajax.seersSessionToken) {
                return;
            }
            var plainAjax = $.ajax;
            $.ajax = function (url, options) {
                var opts = (typeof url === 'object') ? url : $.extend({}, options, { url: url });
                if (!opts || opts.url !== siteapiactionurl) {
                    return plainAjax.apply(this, arguments);
                }
                var done = $.Deferred();
                var tokenPromise = (window.shopify && typeof window.shopify.idToken === 'function')
                    ? window.shopify.idToken()
                    : Promise.reject(new Error('Open the app from your Shopify admin.'));
                tokenPromise.then(function (sessionToken) {
                    opts.headers = $.extend({}, opts.headers, { Authorization: 'Bearer ' + sessionToken });
                    // Also in the form data: some hosting drops the Authorization header (8-Dec-2026).
                    if (typeof FormData !== 'undefined' && opts.data instanceof FormData) {
                        opts.data.append('id_token', sessionToken);
                    } else if (opts.data && typeof opts.data === 'object') {
                        opts.data = $.extend({}, opts.data, { id_token: sessionToken });
                    } else if (typeof opts.data === 'string') {
                        opts.data += (opts.data ? '&' : '') + 'id_token=' + encodeURIComponent(sessionToken);
                    } else {
                        opts.data = { id_token: sessionToken };
                    }
                    plainAjax(opts).then(done.resolve, done.reject);
                }, function (err) {
                    var xhr = { status: 401, responseText: '' };
                    if (typeof opts.error === 'function') { opts.error(xhr, 'error', err); }
                    if (typeof opts.complete === 'function') { opts.complete(xhr, 'error'); }
                    done.reject(xhr, 'error', err);
                });
                return done.promise();
            };
            $.ajax.seersSessionToken = true;
        };
        window.seersAddSessionToken(window.jQuery);
        // Safety net: whatever jQuery the page ends up with once it has loaded.
        document.addEventListener('DOMContentLoaded', function () { window.seersAddSessionToken(window.jQuery); });
    </script>

    <script type="text/javascript" src="{{ secure_asset('js/custom.js') }}"></script>
</head>
<!-- Shopify admin title bar (App Bridge) -->
<ui-title-bar title="{{ $sitename }}">
    {{-- Opens the app's Dashboard section, same as the sidebar item (the old index.php link gave 404; 8-Dec-2026) --}}
    <button onclick="var d = document.querySelector('.seers-cms-sidebar-menu-options[data-page=&quot;Dashboard&quot;]'); if (d) { d.click(); window.scrollTo(0, 0); }">Dashboard</button>
</ui-title-bar>
@include('components.header')

<body class="antialiased">
    <div class="seers-cms-new-main-container">
        <div class="loadingoverlay">
            <div class="loader"></div>
        </div>
        <div>
            @include('components.sidebar')
        </div>
        <div class="seers-cms-new-main-content-container content-section" data-page="Dashboard">
            @include('components.dashboard')
        </div>

        <div class="Polaris-Page Polaris-Page--fullWidth content-section" style="display: none" data-page="Account">
            <div class="Polaris-Page__Content">

                <div class="Polaris-Banner">
                    <p class="Polaris-Heading">Need any other help?</p>
                    <p>We are always here to help you. Please <a class="Polaris-Link" href="mailto:<?php echo $sitemail; ?>"
                            target="_blank">email us</a></p>
                </div>

                <br>
                <div class="Polaris-Banner-hol">
                    <div class="Polaris-Banner">

                        <label class="mt-4">Domain URL:</label>
                        <input class="input-text" type="text" name="user_doamin" id="user_doamin" readonly
                            style="background:#f4f6f8; cursor:not-allowed; color:#637381;" value="<?php if (!empty($current_user['user_domain'])) {
                                echo $current_user['user_domain'];
                            } else {
                                echo $current_user['domain'];
                            } ?>">

                        <label>Email: *</label>
                        <input class="input-text" type="email" name="user_email" id="user_email" readonly
                            style="background:#f4f6f8; cursor:not-allowed; color:#637381;" value="<?php if (!empty($current_user['user_email'])) {
                                echo $current_user['user_email'];
                            } else {
                                echo $current_user['email'];
                            } ?>">

                        <label>Domain Group ID:</label>
                        <div style="display: flex; align-items: center; gap: 8px;">
                            <input class="input-text" type="text" name="data_key" id="user_key" style="flex: 1;"
                                value="<?php echo @$current_user['data_key']; ?>">
                            <button id="lookupKeyBtn" class="customizeSeersBtn"
                                style="margin:0; padding: 8px 8px; margin-bottom: 10px; background:#0061FE; border: none; border-radius:6px;
                                    font-weight: 700 !important; white-space:nowrap; width:100px; height:30px; display:inline-flex; align-items:center; justify-content:center; overflow:hidden;">
                                <span style="color: #fff">Check Key</span>
                            </button>
                        </div>

                        <!-- Lookup status message -->
                        {{-- <p id="keyLookupMsg" style="display:none; margin-top:8px; font-size:13px;"></p>

                            <!-- Update Data Button (hidden by default) -->
                            <button class="customizeSeersBtn" id="updateStoreDataBtn"
                                style="display:none; background:#28a745;">
                                <span>Update Data</span>
                            </button> --}}
                        <!-- Keep but always hidden — triggered by modal button -->
                        <button id="updateStoreDataBtn" style="display:none;"></button>

                        <p class="cooloes-text" style="font-weight: bold;">CONSENT </p>
                        <p class="cooloes-text">
                            By using this plugin, you agree to the
                            href='https://seers.ai/terms-conditions/' target='_blank'>terms and
                            condition</a> and <br> <a href='https://seers.ai/privacy-policy/' target='_blank'>privacy
                                policy</a>, and also agree Seers to use my email and url to <br>
                            create an account and power the cookie banner.
                        </p>
                        <button class="customizeSeersBtn get-more-features-account" id="customizeBtn"
                            data-tab="Preferences">
                            <span>Get More Features</span>
                        </button>
                        <hr style="margin:0 auto 10px; border-bottom:.5px dotted #c1c1c1; width:95%">
                    </div>
                </div>
                <br>

            </div>
        </div>
        <div class="content-section" data-page="Consent-Banner" style="width: 100%; display: none;">
            @include('components.general')
        </div>
        <div class="content-section" data-page="General" style="width: 100%; display: none;">
            @include('components.general')
        </div>
        <div class="content-section" data-page="Appearance" style="width: 100%; display: none;">
            @include('components.settings')
        </div>
        <div class="content-section" data-page="Settings" style="width: 100%; display: none;">
            @include('components.settings')
        </div>
        <div class="content-section" data-page="Visuals" style="width: 100%; display: none;">
            @include('components.visuals')
        </div>
        <div class="content-section" data-page="Tracking-Manager" style="width: 100%; display: none;">
            @include('components.trackingManager')
        </div>
        <div class="content-section" data-page="Frameworks" style="width: 100%; display: none;">
            @include('components.frameworks')
        </div>
        <div class="content-section" data-page="Reports" style="width: 100%; display: none;">
            @include('components.reports')
        </div>
        <div class="content-section" data-page="UserGuide" style="width: 100%; display: none;">
            @include('components.userGuide')
        </div>
        <div class="content-section" data-page="Privacy-Policy" style="width: 100%; display: none;">
            @include('components.privacy-policy')
        </div>
    </div>
    </div>
    <!-- Key Lookup Result Modal -->
    <div id="keyLookupModal"
        style="
    display:none; position:fixed; top:0; left:0; width:100%; height:100%;
    background:rgba(0,0,0,0.5); z-index:9999; align-items:center; justify-content:center;">
        <div
            style="
        background:#fff; border-radius:12px; padding:30px; max-width:480px; width:90%;
        box-shadow:0 4px 20px rgba(0,0,0,0.15); position:relative; text-align:center;">

            <!-- Close Button -->
            <button id="closeKeyModal"
                style="
            position:absolute; top:12px; right:16px; background:none; border:none;
            font-size:20px; cursor:pointer; color:#637381; line-height:1;">
                &times;
            </button>

            <!-- Icon -->
            <div id="modalIcon" style="font-size:40px; margin-bottom:12px;"></div>

            <!-- Title -->
            <h3 id="modalTitle" style="margin:0 0 10px; font-size:18px; font-weight:700;"></h3>

            <!-- Message -->
            <p id="modalMessage" style="margin:0 0 20px; font-size:14px; color:#637381;"></p>

            <!-- Security (4-Dec-2026): linking an existing Seers account needs that account's Seers password -->
            <div id="modalPasswordBox" style="display:none; text-align:left; margin:0 0 16px;">
                <label for="seersPassword" style="font-size:13px; font-weight:600;">Seers account password</label>
                <input class="input-text" type="password" id="seersPassword" autocomplete="current-password"
                    style="width:100%; margin-top:6px;">
                <a href="https://dashboard.seersco.com/password/reset" target="_blank" rel="noopener"
                    style="font-size:12px;">Forgot password?</a>
            </div>

            <!-- Update Data Button (only shown on success) -->
            <button id="modalUpdateBtn"
                style="
            display:none; background:#6CC04A; color:#fff; border:none; border-radius:8px;
            padding:10px 30px; font-size:14px; font-weight:700; cursor:pointer; width:100%;
            margin-bottom:10px;">
                Update Data
            </button>

            <!-- Close Button -->
            <button id="modalCloseBtn"
                style="
            background:#f4f6f8; color:#637381; border:1px solid #ddd; border-radius:8px;
            padding:10px 30px; font-size:14px; font-weight:600; cursor:pointer; width:100%;">
                Close
            </button>
        </div>
    </div>
</body>

<style>
    .get-more-features-account {
        text-align: center;
        justify-content: center;
        margin-left: 10px;
        margin-top: 20px;
        margin-bottom: 20px;
        background: #0061fe;
        border-radius: 10px;
        font-weight: 700 !important;
        font-size: 14px;
        padding: 10px;
        color: #fff;
        border: none;
        width: max-content;
    }
</style>

<script>
    var switchStatus = false;

    $("#myonoffswitch").on('change', function() {
        switchStatus = $(this).is(':checked');
        var user_doamin = $('#user_doamin').val();
        var user_email = $('#user_email').val();
        var data_key = $('#user_key').val();
        toggleCheckedVal(switchStatus, user_doamin, user_email, data_key);
    });

    $('.seers-get-premium').click(function() {
        window.open('https://seers.ai/price-plan', '_blank');
    });

    $(document).ready(function() {
        // Only what the page needs - never print the Shopify token into the page
        var currentUser = <?php echo json_encode(['data_key' => $current_user['data_key'] ?? ''], JSON_HEX_TAG); ?>;

        // Always use PHP-rendered values — never live field values
        var originalDomain = '<?php echo addslashes(!empty($current_user['user_domain']) ? $current_user['user_domain'] : $current_user['domain']); ?>';
        var originalEmail = '<?php echo addslashes(!empty($current_user['user_email']) ? $current_user['user_email'] : $current_user['email']); ?>';
        var originalDataKey = '<?php echo addslashes(@$current_user['data_key']); ?>';
        var token = currentUser['token'];

        // getUserData always uses PHP-rendered original values
        getUserData(switchStatus, originalDomain, originalEmail, originalDataKey, token);

        // Modal helper function
        function showKeyModal(type, icon, title, message) {
            $('#modalIcon').html(icon);
            $('#modalTitle').text(title);
            $('#modalMessage').html(message);

            // Show update button (and the Seers password field) only on success
            if (type === 'success') {
                $('#modalUpdateBtn').show();
                $('#modalPasswordBox').show();
                $('#seersPassword').val('');
                $('#modalTitle').css('color', '#6CC04A');
            } else {
                $('#modalUpdateBtn').hide();
                $('#modalPasswordBox').hide();
                $('#modalTitle').css('color', '#de3618');
            }

            $('#keyLookupModal').css('display', 'flex');
        }

        // Close modal handlers
        $('#closeKeyModal, #modalCloseBtn').on('click', function() {
            $('#keyLookupModal').hide();
            // On close — reset fields if error
            if ($('#modalUpdateBtn').is(':hidden')) {
                $('#user_doamin').val(originalDomain);
                $('#user_email').val(originalEmail);
            }
        });

        // Close modal on outside click
        $('#keyLookupModal').on('click', function(e) {
            if ($(e.target).is('#keyLookupModal')) {
                $('#keyLookupModal').hide();
            }
        });

        // When user types in Domain Group ID field — reset UI only, NO ajax call
        $('#user_key').on('input', function() {
            var newDataKey = $(this).val().trim();

            // Hide update button and message while typing
            $('#updateStoreDataBtn').hide();
            $('#keyLookupMsg').hide();

            // If cleared or same as original — reset fields
            if (!newDataKey || newDataKey === originalDataKey.trim()) {
                $('#user_doamin').val(originalDomain);
                $('#user_email').val(originalEmail);
            }
        });

        // Lookup fires ONLY when user clicks "Check Key" button
        $('#lookupKeyBtn').on('click', function() {
            var newDataKey = $('#user_key').val().trim();

            if (!newDataKey) {
                showKeyModal('error', '', 'Missing Key', 'Please enter a Domain Group ID.');
                return;
            }

            // If same as original — no need to lookup
            if (newDataKey === originalDataKey.trim()) {
                showKeyModal('error', '', 'Already Active',
                    'This is already your current Domain Group ID.');
                return;
            }

            var $btn = $(this);
            $btn.data('original-html', $btn.html());
            loading_show($btn, 'Checking...');

            $.ajax({
                url: siteapiactionurl,
                type: 'POST',
                dataType: 'json',
                data: {
                    method_name: 'lookup_domain_by_key',
                    new_data_key: newDataKey,
                    shop: shop,
                    token: token,
                },
                success: function(response) {
                    if (response.status === 'success') {
                        // Auto-fill Domain URL and Email from lookup response
                        $('#user_doamin').val(response.domain_name);
                        $('#user_email').val(response.user_email);

                        var esc = function (v) { return $('<div>').text(v == null ? '' : String(v)).html(); };
                        showKeyModal('success', '', 'Key Verified',
                            'Domain: <strong>' + esc(response.domain_name) +
                            '</strong><br>' +
                            'Email: <strong>' + esc(response.user_email) +
                            '</strong><br><br>' +
                            'Enter the Seers password of this account, then click "Update Data".');

                    } else {
                        // Reset fields back to original on failure
                        $('#user_doamin').val(originalDomain);
                        $('#user_email').val(originalEmail);

                        showKeyModal('error', '', 'Invalid Key',
                            response.message ||
                            'Invalid Domain Group ID. Please check and try again.');
                    }
                },
                error: function() {
                    $('#user_doamin').val(originalDomain);
                    $('#user_email').val(originalEmail);
                    showKeyModal('error', '', 'Error',
                        'Something went wrong. Please try again.');
                },
                complete: function() {
                    loading_hide($btn);
                }
            });
        });
        // Handle Update Data from modal
        $('#modalUpdateBtn').on('click', function() {
            if (!$('#seersPassword').val()) {
                $('#seersPassword').focus();
                return;
            }
            $('#keyLookupModal').hide();
            $('#updateStoreDataBtn').trigger('click');
        });

        // Handle Update Data button click
        $('#updateStoreDataBtn').on('click', function() {
            var $btn = $(this);
            var new_domain = $('#user_doamin').val().trim();
            var new_data_key = $('#user_key').val().trim();
            var new_email = $('#user_email').val().trim();

            if (!new_domain || !new_data_key || !new_email) {
                flashNotice('Domain URL, Email and Domain Group ID are required.', 'error');
                return;
            }

            $btn.data('original-html', $btn.html());
            loading_show($btn, 'Saving...');

            $.ajax({
                url: siteapiactionurl,
                type: 'POST',
                timeout: 120000,
                dataType: 'json',
                data: {
                    method_name: 'update_store_data',
                    shop: shop,
                    new_domain: new_domain,
                    new_data_key: new_data_key,
                    new_email: new_email,
                    seers_password: $('#seersPassword').val(),
                },
                success: function(response) {
                    if (response.status === 'success') {
                        flashNotice(response.message || 'Data updated successfully!');
                        // Reset all originals to new values
                        originalDomain = new_domain;
                        originalDataKey = new_data_key;
                        originalEmail = new_email;
                        $('#updateStoreDataBtn').hide();
                        $('#keyLookupMsg').hide();

                        // Reload page after 1.5s so user sees success message
                        // This refreshes all banner settings for the new Domain Group ID
                        setTimeout(function() {
                            window.location.reload();
                        }, 1500);

                    } else {
                        flashNotice(response.message || 'Update failed. Please try again.',
                            'error');
                        if (response.error === 'password_reset_required') {
                            window.open('https://dashboard.seersco.com/password/reset', '_blank', 'noopener');
                        }
                    }
                    $('#seersPassword').val('');
                },
                error: function(xhr, status, error) {
                    if (status === 'timeout') {
                        flashNotice(
                            'The request is taking longer than expected. The update may still complete successfully. Please check your store in a few minutes.',
                            'warning');
                    } else if (xhr.status === 504) {
                        flashNotice(
                            'Gateway timeout. The server is taking too long to respond. Please check your store to verify the update completed.',
                            'warning');
                    } else {
                        flashNotice('Something went wrong. Please try again.', 'error');
                    }
                    console.error('AJAX Error:', status, error, xhr.responseText);
                },
                complete: function() {
                    loading_hide($btn);
                }
            });
        });
    });
</script>

<!-- Security (4-Dec-2026): after the security update each shop signs in once to its Seers account. -->
<style>
    #seersSignInModal { display:none; position:fixed; inset:0; background:rgba(33,43,54,0.55); z-index:10000;
        align-items:center; justify-content:center; font-family:Arial, sans-serif; }
    #seersSignInModal .ssi-card { background:#fff; border-radius:8px; padding:28px 28px 24px; max-width:440px; width:92%;
        box-shadow:0 8px 24px rgba(33,43,54,0.2); text-align:left; box-sizing:border-box; }
    #seersSignInModal .ssi-icon { width:44px; height:44px; border-radius:50%; background:#e8f0ff; color:#0061FE;
        display:flex; align-items:center; justify-content:center; font-size:22px; margin-bottom:14px; }
    #seersSignInModal h3 { margin:0 0 8px; font-size:18px; font-weight:700; color:#212b36; }
    #seersSignInModal .ssi-intro { margin:0 0 22px; font-size:14px; line-height:1.5; color:#637381; }
    #seersSignInModal label { display:block; font-size:13px; font-weight:600; color:#212b36; margin:0 0 6px; }
    #seersSignInModal input { display:block; width:100%; height:38px; box-sizing:border-box; padding:0 10px; margin:0 0 16px;
        font-size:14px; color:#212b36; border:1px solid #c4cdd5; border-radius:6px; background:#fff; outline:none; }
    #seersSignInModal input:focus { border-color:#0061FE; box-shadow:0 0 0 3px rgba(0,97,254,0.15); }
    #seersSignInModal input[readonly] { background:#f4f6f8; color:#637381; cursor:not-allowed; }
    #seersSignInModal .ssi-error { display:none; margin:-8px 0 12px; padding:8px 10px; font-size:13px; color:#de3618;
        background:#fbeae5; border:1px solid #f3b4a6; border-radius:4px; }
    #seersSignInModal .ssi-btn { display:block; width:100%; height:40px; margin:4px 0 0; border:none; border-radius:4px;
        background:#0061FE; color:#fff; font-size:14px; font-weight:700; cursor:pointer; }
    #seersSignInModal .ssi-btn:hover { background:#0052d6; }
    #seersSignInModal .ssi-btn:disabled { opacity:0.7; cursor:default; }
    #seersSignInModal .ssi-btn span { color:#fff; }
    #seersSignInModal .ssi-help { margin:16px 0 0; font-size:13px; line-height:1.5; color:#637381; text-align:center; }
    #seersSignInModal .ssi-help a { color:#0061FE; font-weight:600; text-decoration:none; }
    #seersSignInModal .ssi-help a:hover { text-decoration:underline; }
</style>
<div id="seersSignInModal" role="dialog" aria-modal="true" aria-labelledby="seersSignInTitle">
    <div class="ssi-card">
        <div class="ssi-icon" aria-hidden="true">&#128274;</div>
        <h3 id="seersSignInTitle">Sign in to your Seers account</h3>
        <p class="ssi-intro">
            We've updated the app's security. Please sign in once to keep managing your cookie banner.
            Your banner keeps showing on your store.
        </p>
        <label for="seersSignInEmail">Email</label>
        <input type="email" id="seersSignInEmail" readonly>
        <label for="seersSignInPassword">Seers password</label>
        <input type="password" id="seersSignInPassword" autocomplete="current-password" placeholder="Enter your Seers password">
        <p id="seersSignInError" class="ssi-error"></p>
        <button id="seersSignInBtn" class="ssi-btn" type="button">
            <span>Sign in</span>
        </button>
        <p class="ssi-help">
            Forgot your password, or never set one?<br>
            <a href="https://dashboard.seersco.com/password/reset" target="_blank" rel="noopener">Reset it here</a>, then come back and sign in.
        </p>
    </div>
</div>
<script>
    $(function () {
        function showSeersSignIn(email) {
            $('#seersSignInEmail').val(email || $('#user_email').val() || '');
            $('#seersSignInPassword').val('');
            $('#seersSignInError').hide();
            $('#seersSignInModal').css('display', 'flex');
        }

        // Any app action answered "signin_required" (this shop is not linked to its Seers account yet): ask once.
        $(document).ajaxSuccess(function (event, xhr, settings, data) {
            if (settings && settings.url === siteapiactionurl && data && data.status === 'signin_required') {
                showSeersSignIn(data.email);
            }
        });

        $('#seersSignInPassword').on('keydown', function (e) {
            if (e.key === 'Enter' || e.keyCode === 13) {
                e.preventDefault();
                $('#seersSignInBtn').trigger('click');
            }
        });

        $('#seersSignInBtn').on('click', function () {
            var password = $('#seersSignInPassword').val();
            if (!password) {
                $('#seersSignInPassword').focus();
                return;
            }
            var $btn = $(this);
            loading_show($btn, 'Signing in...');
            $.ajax({
                url: siteapiactionurl,
                type: 'POST',
                dataType: 'json',
                data: { method_name: 'sign_in_seers', shop: shop, seers_password: password },
                success: function (response) {
                    if (response.status === 'success') {
                        $('#seersSignInModal').hide();
                        flashNotice(response.message || 'Signed in.');
                        setTimeout(function () { window.location.reload(); }, 1000);
                        return;
                    }
                    var msg = $('<div>').text(response.message || 'Email or password is incorrect.').html();
                    if (response.error === 'password_reset_required') {
                        msg += ' <a href="https://dashboard.seersco.com/password/reset" target="_blank" rel="noopener">Reset your password</a>';
                    }
                    $('#seersSignInError').html(msg).show();
                },
                error: function () {
                    $('#seersSignInError').text('Something went wrong. Please try again.').show();
                },
                complete: function () {
                    $('#seersSignInPassword').val('');
                    loading_hide($btn);
                }
            });
        });
    });
</script>

</html>
