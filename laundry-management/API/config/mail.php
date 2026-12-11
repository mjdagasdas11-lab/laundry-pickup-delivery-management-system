<?php
/**
 * Email settings (Gmail SMTP). This folder is blocked from the web by .htaccess.
 *
 * HOW TO SET UP GMAIL (one time):
 *  1. Sign in to the Gmail account that will SEND the codes (e.g. washify.laundry@gmail.com).
 *  2. Turn on 2-Step Verification: https://myaccount.google.com/security
 *  3. Create an App Password: https://myaccount.google.com/apppasswords
 *     (name it "Washify"). Google shows a 16-letter password.
 *  4. Paste the Gmail address and that 16-letter password below (spaces are fine).
 *
 * Your normal Gmail password will NOT work here, only an App Password.
 * Never share this file or upload it to GitHub with real values in it.
 */
declare(strict_types=1);

const MAIL_USERNAME   = 'mjdagasdas11@gmail.com';        // Gmail address that sends the emails
const MAIL_APP_PASSWORD = 'cftt ztsn zdng syzw';     // 16-character Google App Password
const MAIL_FROM_NAME  = 'Washify Laundry';

const MAIL_HOST       = 'smtp.gmail.com';
const MAIL_PORT       = 465;                         // 465 = SSL, 587 = TLS
const MAIL_ENCRYPTION = 'ssl';                       // 'ssl', 'tls' or 'none' (none is for local testing only)

// If you see "certificate verify failed" on XAMPP/Windows, set this to false
// (or better, set openssl.cafile in php.ini). Keep true on a real server.
const MAIL_VERIFY_SSL = true;

// Code rules
const CODE_TTL_MINUTES   = 10;   // how long a code works
const CODE_MAX_ATTEMPTS  = 5;    // wrong guesses allowed per code
const CODE_RESEND_SECONDS = 60;  // wait between emails to the same address
const CODE_MAX_PER_HOUR  = 6;    // emails per address per hour
