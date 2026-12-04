<?php

namespace App\Enum;

enum EvaluationGrilleStatutEnum: string
{
    case EN_COURS = 'en_cours';
    case VALIDEE = 'validee';

    public function getLibelle(): string
    {
        return match ($this) {
            self::EN_COURS => 'En cours',
            self::VALIDEE => 'Validée',
        };
    }
}