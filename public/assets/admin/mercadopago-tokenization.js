(() => {
    'use strict';

    const form = document.querySelector('[data-mp-tokenizer]');
    if (!form) return;

    if (form.dataset.mpInitialized === 'true') return;
    form.dataset.mpInitialized = 'true';

    const status = document.getElementById('mp-token-status');
    const button = document.getElementById('mp-tokenize');
    const progress = document.getElementById('mp-token-progress');
    const subscriptionForm = document.getElementById('mp-subscription-form');
    const preapprovalButton = document.getElementById('mp-create-preapproval');
    const preapprovalStatus = document.getElementById('mp-preapproval-status');
    const tokenInput = document.getElementById('mp-card-token');
    const payerEmailInput = document.getElementById('mp-payer-email');
    const requiresIdentification = form.dataset.requiresIdentification === 'true';
    const identificationType = requiresIdentification
        ? document.getElementById('form-checkout__identificationType')
        : null;
    const secureFieldStyle = {
        color: '#1f2937',
        fontFamily: 'system-ui, -apple-system, Segoe UI, sans-serif',
        fontSize: '15px',
        height: '21px',
        padding: '10px 12px',
        placeholderColor: '#7d8492',
        width: '100%',
    };
    let cardFormReady = false;
    let identificationTypesReady = !requiresIdentification;
    let pendingFetches = 0;
    let preapprovalRequested = false;
    let preapprovalSubmitting = false;
    let payerEmailSnapshot = '';
    let payerEmailOriginal = '';

    const publicKey = form.dataset.publicKey.trim();
    if (!window.MercadoPago || !publicKey.startsWith('TEST-')) {
        status.textContent = 'No fue posible cargar Mercado Pago Sandbox.';
        return;
    }

    const safe = value => String(value ?? '')
        .replace(/(?:TEST|APP_USR)-\S+/gi, '[credential redacted]')
        .replace(/[\r\n\t]+/g, ' ')
        .slice(0, 240);
    const reportInitializationError = error => {
        const diagnostic = {
            stage: 'card_form_mount',
            name: safe(error?.name || 'CardFormMountError'),
            code: safe(error?.code || error?.status || 'unknown'),
            message: safe(error?.message || error),
        };
        console.warn('Mercado Pago CardForm initialization failed', diagnostic);
        status.textContent = `No fue posible montar los campos seguros de Mercado Pago. Código: ${diagnostic.code}.`;
    };
    const reportPreapprovalStage = stage => {
        console.info('Mercado Pago sandbox preapproval', { stage });
        preapprovalStatus.dataset.stage = stage;
    };
    const emailField = document.getElementById('form-checkout__cardholderEmail');
    const isValidEmail = value => value.length <= 255 && /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value);
    const capturePayerEmail = () => {
        const candidate = emailField.value.trim();
        payerEmailSnapshot = isValidEmail(candidate) ? candidate : '';
        console.info('Mercado Pago payer email snapshot', {
            stage: 'email_snapshot_captured',
            email_snapshot_present: payerEmailSnapshot !== '',
            email_snapshot_length: payerEmailSnapshot.length,
            email_snapshot_valid: payerEmailSnapshot !== '',
        });
        if (tokenInput.value && payerEmailInput.value !== payerEmailSnapshot) {
            preapprovalButton.disabled = true;
        }
    };
    ['input', 'change', 'blur'].forEach(eventName => emailField.addEventListener(eventName, capturePayerEmail));
    // Capture the operator-entered value before MercadoPago.js handles the submit.
    form.addEventListener('submit', () => {
        payerEmailOriginal = emailField.value.trim();
        capturePayerEmail();
    }, { capture: true });
    console.info('Mercado Pago sandbox preapproval elements', {
        buttonFound: Boolean(preapprovalButton),
        formFound: Boolean(subscriptionForm),
        tokenInputFound: Boolean(tokenInput),
        emailInputFound: Boolean(payerEmailInput),
    });

    preapprovalButton.addEventListener('click', () => {
        if (preapprovalRequested || preapprovalSubmitting || !tokenInput.value) return;
        reportPreapprovalStage('preapproval_submit_clicked');
        if (!subscriptionForm.reportValidity()) {
            preapprovalStatus.textContent = 'Revisa los campos requeridos antes de crear la preapproval.';
            reportPreapprovalStage('preapproval_form_invalid');
            return;
        }
        reportPreapprovalStage('preapproval_form_valid');
        preapprovalRequested = true;
        preapprovalButton.disabled = true;
        subscriptionForm.requestSubmit();
    });
    reportPreapprovalStage('preapproval_listener_attached');

    subscriptionForm.addEventListener('submit', event => {
        if (preapprovalSubmitting || !tokenInput.value) {
            event.preventDefault();
            return;
        }
        preapprovalSubmitting = true;
        preapprovalButton.disabled = true;
        preapprovalStatus.textContent = 'Enviando una única solicitud de preapproval sandbox…';
        reportPreapprovalStage('preapproval_submit_started');
    });

    let cardForm;
    try {
        const mercadoPago = new window.MercadoPago(publicKey, { locale: 'es-MX' });
        const cardFormFields = {
            id: 'form-checkout',
            cardNumber: { id: 'form-checkout__cardNumber', placeholder: 'Número de tarjeta', style: secureFieldStyle },
            expirationDate: { id: 'form-checkout__expirationDate', placeholder: 'MM/AA', style: secureFieldStyle },
            securityCode: { id: 'form-checkout__securityCode', placeholder: 'CVV', style: secureFieldStyle },
            cardholderName: { id: 'form-checkout__cardholderName', placeholder: 'Titular de prueba' },
            issuer: { id: 'form-checkout__issuer', placeholder: 'Emisor' },
            installments: { id: 'form-checkout__installments', placeholder: 'Cuotas' },
            cardholderEmail: { id: 'form-checkout__cardholderEmail', placeholder: 'Email comprador test' },
        };
        if (requiresIdentification) {
            cardFormFields.identificationType = { id: 'form-checkout__identificationType', placeholder: 'Tipo' };
            cardFormFields.identificationNumber = { id: 'form-checkout__identificationNumber', placeholder: 'Identificación de prueba' };
        }

        cardForm = mercadoPago.cardForm({
            amount: form.dataset.amount,
            iframe: true,
            form: cardFormFields,
            callbacks: {
                onFormMounted: error => {
                    if (error) {
                        reportInitializationError(error);
                        return;
                    }
                },
                onIdentificationTypesReceived: (error, data) => {
                    if (!requiresIdentification) return;

                    const types = Array.isArray(data) ? data.filter(type => type?.id && type?.name) : [];
                    const diagnostic = {
                        stage: 'identification_types',
                        code: safe(error?.code || error?.status || (types.length ? 'ok' : 'empty')),
                        message: safe(error?.message || error || ''),
                        count: types.length,
                        types: types.map(type => ({ id: safe(type.id), name: safe(type.name) })),
                    };

                    if (error || types.length === 0) {
                        identificationTypesReady = false;
                        identificationType.replaceChildren();
                        button.disabled = true;
                        status.textContent = 'Mercado Pago no devolvió tipos de identificación para México.';
                        console.warn('Mercado Pago identification types unavailable', diagnostic);
                        return;
                    }

                    identificationType.replaceChildren(...types.map(type => {
                        const option = document.createElement('option');
                        option.value = type.id;
                        option.textContent = type.name;
                        return option;
                    }));
                    identificationTypesReady = true;
                    console.info('Mercado Pago identification types received', diagnostic);
                },
                onReady: () => {
                    cardFormReady = true;
                    button.disabled = !identificationTypesReady || pendingFetches > 0;
                    status.textContent = identificationTypesReady
                        ? 'Campos seguros listos. Usa únicamente datos oficiales de prueba.'
                        : 'Campos seguros listos, pero faltan los tipos de identificación de Mercado Pago.';
                },
                onSubmit: event => {
                    event.preventDefault();
                    button.disabled = true;
                    const data = cardForm.getCardFormData();
                    if (!data.token || !payerEmailSnapshot) {
                        status.textContent = 'Mercado Pago no devolvió un token válido. Revisa los datos de prueba.';
                        return;
                    }
                    tokenInput.value = data.token;
                    payerEmailInput.value = payerEmailSnapshot;
                    subscriptionForm.hidden = false;
                    const emailTransferReady = payerEmailInput.value === payerEmailSnapshot;
                    preapprovalButton.disabled = !emailTransferReady;
                    preapprovalStatus.textContent = 'Token listo. Revisa el plan antes de crear la preapproval sandbox.';
                    console.info('Mercado Pago payer email transfer', {
                        stage: 'payer_email_transferred',
                        sdk_visible_email_length: emailField.value.length,
                        preapproval_email_length: payerEmailInput.value.length,
                        snapshot_equals_preapproval: emailTransferReady,
                        snapshot_matches_expected_test_email: payerEmailSnapshot === 'test_payer_123456@testuser.com',
                    });
                    if (form.dataset.providerEnvironment === 'sandbox') {
                        const buyerTestUserId = '3719394376';
                        console.info('Mercado Pago sandbox payerEmailDebug', {
                            original: payerEmailOriginal,
                            visibleAfterSdk: emailField.value,
                            sdkCardholderEmail: String(data.cardholderEmail ?? ''),
                            preapprovalEmail: payerEmailInput.value,
                            buyerTestUserId,
                            visibleEqualsBuyerId: emailField.value === buyerTestUserId,
                            sdkEqualsBuyerId: String(data.cardholderEmail ?? '') === buyerTestUserId,
                            preapprovalEqualsBuyerId: payerEmailInput.value === buyerTestUserId,
                        });
                    }
                    reportPreapprovalStage('token_ready');
                    button.disabled = true;
                    status.textContent = 'Card token generado. No se creó ninguna suscripción ni cobro.';
                },
                onFetching: () => {
                    pendingFetches += 1;
                    progress.hidden = false;
                    button.disabled = true;
                    return () => {
                        pendingFetches = Math.max(0, pendingFetches - 1);
                        progress.hidden = pendingFetches === 0;
                        button.disabled = !cardFormReady || !identificationTypesReady || tokenInput.value !== '' || pendingFetches > 0;
                    };
                },
            },
        });
    } catch (error) {
        reportInitializationError(error);
    }
})();
