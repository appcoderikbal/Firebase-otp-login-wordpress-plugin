jQuery(document).ready(function($) {
    if (typeof firebase_otp_config === 'undefined') {
        console.error("Firebase config is missing!");
        return;
    }

    // Initialize Intl-Tel-Input
    const phoneInput = document.querySelector("#phone-number");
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

    // Set up invisible recaptcha
    window.recaptchaVerifier = new firebase.auth.RecaptchaVerifier('send-otp-btn', {
        'size': 'invisible',
        'callback': (response) => {
            // reCAPTCHA solved
        }
    });

    let confirmationResultObj = null;

    function showMessage(msg, type = 'error') {
        const msgDiv = $('#firebase-otp-message');
        msgDiv.text(msg).removeClass('error success').addClass(type).fadeIn();
    }

    function toggleLoader(btnId, show) {
        const btn = $(btnId);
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

    $('#send-otp-btn').on('click', function() {
        const phoneNumber = iti.getNumber();
        const msgDiv = $('#firebase-otp-message');
        
        msgDiv.hide();
        
        if (!iti.isValidNumber()) {
            showMessage('Please enter a valid phone number.');
            return;
        }

        toggleLoader('#send-otp-btn', true);
        const appVerifier = window.recaptchaVerifier;

        auth.signInWithPhoneNumber(phoneNumber, appVerifier)
            .then((confirmationResult) => {
                window.confirmationResult = confirmationResult;
                confirmationResultObj = confirmationResult;
                
                $('#step-1').fadeOut(300, function() {
                    $('#step-2').fadeIn();
                });
                showMessage('OTP sent successfully!', 'success');
                toggleLoader('#send-otp-btn', false);
            }).catch((error) => {
                console.error("SMS not sent", error);
                showMessage('Error: ' + error.message);
                toggleLoader('#send-otp-btn', false);
                if (window.grecaptcha) grecaptcha.reset();
            });
    });

    $('#verify-otp-btn').on('click', function() {
        const code = $('#otp-code').val().trim();
        
        if (!code || code.length !== 6) {
            showMessage('Please enter a valid 6-digit OTP.');
            return;
        }

        toggleLoader('#verify-otp-btn', true);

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
                            toggleLoader('#verify-otp-btn', false);
                            auth.signOut();
                        }
                    },
                    error: function() {
                        showMessage('An error occurred while connecting to the server.');
                        toggleLoader('#verify-otp-btn', false);
                        auth.signOut();
                    }
                });
            });

        }).catch((error) => {
            console.error("Bad verification code", error);
            showMessage('Invalid OTP: ' + error.message);
            toggleLoader('#verify-otp-btn', false);
        });
    });

    $('#resend-otp').on('click', function(e) {
        e.preventDefault();
        $('#step-2').hide();
        $('#step-1').show();
        showMessage('You can request a new code now.', 'success');
    });
});
