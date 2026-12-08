import './styles/app.css';
import './bootstrap';
import $ from 'jquery';
import Inputmask from 'inputmask';

Inputmask('+38 (999) 999-99-99').mask('#sign_up input[name=phone]');

function validateEmail(email) {
    const regex = /^([a-zA-Z0-9_.+-])+\@(([a-zA-Z0-9-])+\.)+([a-zA-Z0-9]{2,4})+$/;

    return regex.test(email);
}

function looksLikeBotName(value) {
    const trimmed = (value || '').trim();
    if (!trimmed) {
        return false;
    }

    // Longer than 10 chars with no whitespace → reject (bot-style random tokens).
    if (trimmed.length > 10 && !/\s/u.test(trimmed)) {
        return true;
    }

    return false;
}

function isValidUaPhone(phone) {
    const digits = String(phone || '').replace(/\D+/g, '');

    return /^380\d{9}$/.test(digits) || /^0\d{9}$/.test(digits);
}

$('#sign_up .email input').on('input', () => {
    $('#sign_up .email .error').slideUp(500);
    $('#sign_up input[name=email]').removeClass('red-border');
});

$('#sign_up .password input, #sign_up .password_confirm input').on('input', () => {
    $('#sign_up .password .error, #sign_up .password_confirm .error').slideUp(500);
    $('#sign_up input[name=password]').removeClass('red-border');
    $('#sign_up input[name=password_confirm]').removeClass('red-border');
});

$('#sign_up').on('submit', (e) => {
    e.preventDefault();

    const email = $('#sign_up input[name=email]').val();
    const name = $('#sign_up input[name=name]').val();
    const surname = $('#sign_up input[name=surname]').val();
    const phone = $('#sign_up input[name=phone]').val();
    const password = $('#sign_up input[name=password]').val();
    const passwordConfirm = $('#sign_up input[name=password_confirm]').val();
    const website = $('#sign_up input[name=website]').val() || '';

    let valid = true;

    if (looksLikeBotName(name) || looksLikeBotName(surname)) {
        $('#sign_up input[name=name]').addClass('red-border');
        $('#sign_up .name-error').text('Некоректне імʼя або прізвище').slideDown(200);
        valid = false;
    } else {
        $('#sign_up input[name=name]').removeClass('red-border');
        $('#sign_up .name-error').text('').hide();
    }

    if (!isValidUaPhone(phone)) {
        $('#sign_up input[name=phone]').addClass('red-border');
        $('#sign_up .phone-error').text('Некоректний номер телефону').slideDown(200);
        valid = false;
    } else {
        $('#sign_up input[name=phone]').removeClass('red-border');
        $('#sign_up .phone-error').text('').hide();
    }

    if (email && ! validateEmail(email)) {
        $('#sign_up input[name=email]').addClass('red-border');
        $('#sign_up .email .error').text('Невалідний email').slideDown(200);
        valid = false;
    } else {
        $('#sign_up input[name=email]').removeClass('red-border');
        $('#sign_up .email .error').text('');
    }

    if (password.length < 6) {
        $('#sign_up input[name=password]').addClass('red-border');
        $('#sign_up .password .error').text('Мінімальна довжина пароля 6 символів').slideDown(200);
        valid = false;
    } else {
        $('#sign_up input[name=password]').removeClass('red-border');
        $('#sign_up .password .error').text('');
    }

    if (password === passwordConfirm) {
        if (password.length >= 6) {
            $('#sign_up input[name=password]').removeClass('red-border');
            $('#sign_up input[name=password_confirm]').removeClass('red-border');
            $('#sign_up .password .error').text('');
        }
    } else {
        $('#sign_up input[name=password]').addClass('red-border');
        $('#sign_up input[name=password_confirm]').addClass('red-border');
        $('#sign_up .password .error').text('Паролі не співпадають').slideDown(200);
        valid = false;
    }

    if (valid && email && validateEmail(email) && password.length >= 6 && password === passwordConfirm) {
        $.post('/sign-up', { email, name, surname, phone, password, website }, (data) => {
            const response = JSON.parse(data);

            if (response.error) {
                $('#sign_up input[name=email]').addClass('red-border');
                const message = response.error === 'Email already exists'
                    ? 'Даний email вже існує'
                    : response.error;
                $('#sign_up .email .error').text(message).slideDown(200);
            } else {
                $('#sign_up').html('<p style="text-align: center; margin-top: 50px; line-height: 2;">Інструкція для підтвердження email<br> відправлена вам на пошту</p>');
            }
        });
    }
});
