<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken as Base;

/**
 * Protection CSRF de Laravel, sans le cookie « XSRF-TOKEN ».
 *
 * Ce cookie n'existe que pour les bibliothèques JavaScript (axios…) qui
 * recopient le jeton d'elles-mêmes ; il est volontairement lisible par
 * JavaScript, donc sans HttpOnly. L'application n'en a pas l'usage : ses
 * formulaires portent @csrf et ses appels fetch envoient le jeton dans le
 * corps ou dans l'en-tête X-CSRF-TOKEN. La vérification est inchangée.
 */
class ValidateCsrfToken extends Base
{
    protected $addHttpCookie = false;
}
