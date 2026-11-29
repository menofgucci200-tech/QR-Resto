<?php

namespace App\Exceptions;

use DomainException;

/** Erreur métier affichable telle quelle à l'utilisateur. */
class OrderException extends DomainException {}
