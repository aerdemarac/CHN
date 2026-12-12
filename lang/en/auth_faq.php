<?php
declare(strict_types=1);

return [
    'faq.open' => 'Open help and frequently asked questions',
    'faq.tooltip' => 'Help & FAQ',
    'faq.title' => 'Help & FAQ',
    'faq.subtitle' => 'Quick answers without signing in',
    'faq.close' => 'Close the help window',
    'faq.welcome' => "Hello! I can answer common questions about signing in and registering.\nChoose a question below or type a keyword to find it.",
    'faq.topics' => 'Common questions',
    'faq.search_label' => 'Search questions',
    'faq.search_placeholder' => 'Type a keyword, e.g. password',
    'faq.no_results' => 'No question matches your search. Try another word.',
    'faq.disclaimer' => 'These answers are general help, not medical advice. In an emergency, call 112.',

    'faq.banned.question' => 'My account is suspended. What can I do?',
    'faq.banned.answer' => "An administrator suspended your account. We sent you an email titled \"Your CHN account was suspended\" that explains the reason. Please check your inbox and the spam / junk folder.\nIf you think this is a mistake, reply to that email. Only an administrator can lift a suspension.\nThe Emergency button still works without an account.",
    'faq.banned.keywords' => 'suspended, banned, ban, blocked, disabled, account closed',

    'faq.verify.question' => 'I did not get the verification email.',
    'faq.verify.answer' => "Look for the email \"Verify your CHN account\" in your inbox and in the spam / junk folder, and check that you typed your email address correctly.\nTo get a new link, log in with your email and password, then click \"Resend verification email\" below the message.\nIf the email address was wrong, register again with the correct one.",
    'faq.verify.keywords' => 'verification, verify, confirm, activation, activate, link, resend, not verified, mail',

    'faq.national_id.question' => 'My T.C. Kimlik No or passport number is rejected.',
    'faq.national_id.answer' => "T.C. Kimlik No: exactly 11 digits, the first digit is not 0, and it must be a real, valid number. Please type it again carefully.\nIf you are not a citizen of Türkiye, choose your real nationality and enter your passport or ID number: 5 to 50 letters or digits (spaces and hyphens are allowed).",
    'faq.national_id.keywords' => 'tc, kimlik, national id, identity, passport, id number, nationality, rejected, invalid',

    'faq.register_error.question' => 'Registration only says "Something went wrong".',
    'faq.register_error.answer' => "Usually this means the email address is already registered. One email address can have only one account, so try logging in with it or use \"Forgot password?\".\nNames may only use English and Turkish letters (for example ç, ğ, ı, ö, ş, ü), spaces, apostrophes, dots and hyphens. Letters like é or Cyrillic letters are not accepted.\nAll fields of the form are required.",
    'faq.register_error.keywords' => 'register, registration, sign up, something went wrong, error, characters, letters, name, email already, duplicate',

    'faq.password.question' => 'I forgot my password. How do I reset it?',
    'faq.password.answer' => "On the login page, click \"Forgot password?\" and enter the email address of your verified account. We will send you a one-time reset link that is valid for 30 minutes. Check the spam / junk folder too.\nYour new password must have at least 8 characters, with at least one letter and one digit.",
    'faq.password.keywords' => 'password, forgot, reset, change, new password, rules, 8 characters',

    'faq.roles.question' => 'How do I register as a doctor, staff member or admin?',
    'faq.roles.answer' => "The Register page creates patient accounts only. Doctor, healthcare staff and admin accounts are created by a CHN administrator, and they can log in right away without email verification.\nIf you work at a public hospital, ask your administrator for an account.",
    'faq.roles.keywords' => 'doctor, staff, nurse, admin, administrator, role, hospital employee, account type',

    'faq.locked.question' => 'It says "Too many failed login attempts".',
    'faq.locked.answer' => "After 5 wrong passwords in a row, the account is locked for 15 minutes. While it is locked, even the correct password does not work.\nWait 15 minutes, then type your password carefully: check Caps Lock and use the eye button to see what you typed. If you do not remember it, use \"Forgot password?\".",
    'faq.locked.keywords' => 'locked, lockout, too many, attempts, failed, wrong password, incorrect, wait, 15 minutes',

    'faq.urgent.question' => 'I need urgent medical help but have no account.',
    'faq.urgent.answer' => "If a life may be in danger, call 112 now.\nYou can also press the red Emergency button on this page. It works without an account and sends your location to hospital staff. It is an extra alert, not a replacement for calling 112.",
    'faq.urgent.keywords' => 'emergency, urgent, 112, ambulance, help, no account, location',
];
