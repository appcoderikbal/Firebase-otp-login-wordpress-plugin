(function($) {
    function initFirebasePlugin() {
        if (typeof firebase_otp_config === 'undefined') {
            console.error("Firebase config is missing!");
            return;
        }

        // Initialize Firebase
        const firebaseConfig = {
            apiKey: firebase_otp_config.apiKey,
            authDomain: firebase_otp_config.authDomain,
            projectId: firebase_otp_config.projectId,
            storageBucket: firebase_otp_config.storageBucket,
            messagingSenderId: firebase_otp_config.messagingSenderId,
            appId: firebase_otp_config.appId
        };
        
        if (!firebase.apps.length) {
            firebase.initializeApp(firebaseConfig);
        }
        const auth = firebase.auth();
        auth.useDeviceLanguage();

        function initFirebaseOTP() {
            $('.firebase-otp-container').each(function() {
                const container = $(this);
                
                // Prevent double initialization
                if (container.data('initialized')) return;
                container.data('initialized', true);

                const phoneInput = container.find(".phone-number")[0];
                let iti = null;
                
                if (phoneInput) {
                    iti = window.intlTelInput(phoneInput, {
                        separateDialCode: true,
                        initialCountry: "auto",
                        geoIpLookup: function(success, failure) {
                            $.get("https://ipinfo.io", function() {}, "jsonp").always(function(resp) {
                                var countryCode = (resp && resp.country) ? resp.country : "us";
                                success(countryCode);
                            });
                        },
                        utilsScript: "https://cdnjs.cloudflare.com/ajax/libs/intl-tel-input/17.0.19/js/utils.js"
                    });
                }

                const sendOtpBtn = container.find('.send-otp-btn');
                const sendOtpBtnId = sendOtpBtn.attr('id');
                let recaptchaVerifier = null;
                
                try {
                    recaptchaVerifier = new firebase.auth.RecaptchaVerifier(sendOtpBtnId, {
                        'size': 'invisible',
                        'callback': (response) => {
                            // reCAPTCHA solved
                        }
                    });
                } catch(e) {
                    console.error("Recaptcha error:", e);
                }

                let confirmationResultObj = null;

                function showMessage(msg, type = 'error') {
                    const msgDiv = container.find('.firebase-otp-message');
                    msgDiv.text(msg).removeClass('error success').addClass(type).fadeIn();
                }

                function toggleLoader(btn, show) {
                    const text = btn.find('.btn-text');
                    const loader = btn.find('.btn-loader');
                    
                    if (show) {
                        btn.prop('disabled', true);
                        text.css('visibility', 'hidden');
                        loader.show();
                    } else {
                        btn.prop('disabled', false);
                        text.css('visibility', 'visible');
                        loader.hide();
                    }
                }

                sendOtpBtn.on('click', function() {
                    const phoneNumber = iti.getNumber();
                    const msgDiv = container.find('.firebase-otp-message');
                    
                    msgDiv.hide();
                    
                    if (!iti.isValidNumber()) {
                        showMessage('Please enter a valid phone number.');
                        return;
                    }

                    toggleLoader(sendOtpBtn, true);

                    auth.signInWithPhoneNumber(phoneNumber, recaptchaVerifier)
                        .then((confirmationResult) => {
                            confirmationResultObj = confirmationResult;
                            
                            container.find('.step-1').fadeOut(300, function() {
                                container.find('.step-2').fadeIn();
                            });
                            showMessage('OTP sent successfully!', 'success');
                            toggleLoader(sendOtpBtn, false);
                        }).catch((error) => {
                            console.error("SMS not sent", error);
                            showMessage('Error: ' + error.message);
                            toggleLoader(sendOtpBtn, false);
                            if (window.grecaptcha) grecaptcha.reset();
                        });
                });

                container.find('.verify-otp-btn').on('click', function() {
                    const code = container.find('.otp-code').val().trim();
                    const verifyBtn = $(this);
                    
                    if (!code || code.length !== 6) {
                        showMessage('Please enter a valid 6-digit OTP.');
                        return;
                    }

                    toggleLoader(verifyBtn, true);

                    confirmationResultObj.confirm(code).then((result) => {
                        const user = result.user;
                        
                        user.getIdToken().then(function(idToken) {
                            showMessage('Authenticating...', 'success');
                            
                            $.ajax({
                                url: firebase_otp_config.ajax_url,
                                type: 'POST',
                                data: {
                                    action: 'firebase_otp_verify',
                                    nonce: firebase_otp_config.nonce,
                                    idToken: idToken
                                },
                                success: function(response) {
                                    if (response.success) {
                                        showMessage('Login successful! Redirecting...', 'success');
                                        setTimeout(() => {
                                            window.location.href = response.data.redirect || '/';
                                        }, 1000);
                                    } else {
                                        showMessage('Server Error: ' + response.data.message);
                                        toggleLoader(verifyBtn, false);
                                        auth.signOut();
                                    }
                                },
                                error: function() {
                                    showMessage('An error occurred while connecting to the server.');
                                    toggleLoader(verifyBtn, false);
                                    auth.signOut();
                                }
                            });
                        });

                    }).catch((error) => {
                        console.error("Bad verification code", error);
                        showMessage('Invalid OTP: ' + error.message);
                        toggleLoader(verifyBtn, false);
                    });
                });

                container.find('.resend-otp').on('click', function(e) {
                    e.preventDefault();
                    container.find('.step-2').hide();
                    container.find('.step-1').show();
                    showMessage('You can request a new code now.', 'success');
                });
            });
        }

        // Initialize on ready
        initFirebaseOTP();

        // Listen for Elementor popup open event to initialize if it was loaded dynamically
        $(document).on('elementor/popup/show', function() {
            initFirebaseOTP();
        });
    }

    if (document.readyState === 'complete' || document.readyState === 'interactive') {
        setTimeout(initFirebasePlugin, 1);
    } else {
        document.addEventListener('DOMContentLoaded', initFirebasePlugin);
    }
})(jQuery);
