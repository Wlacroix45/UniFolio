<?php

namespace App\Enum;

enum GrilleVisibiliteEnum: string
{
    case PRIVEE = 'privee';
    case PUBLIQUE = 'publique';

    public function getLibelle(): string
    {
        return match ($this) {
            self::PRIVEE => 'Privée (département)',
            self::PUBLIQUE => 'Publique (tout l\'IUT)',
        };
    }

    /**
     * @return array<string, self>
     */
    public static function choices(): array
    {
        return [
            self::PRIVEE->getLibelle() => self::PRIVEE,
            self::PUBLIQUE->getLibelle() => self::PUBLIQUE,
        ];
    }
}