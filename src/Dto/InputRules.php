<?php

declare(strict_types=1);

namespace App\Dto;

/**
 * Règles de saisie partagées par les DTOs : elles empêchent d'injecter du contenu libre (liens, balises,
 * adresses email) dans des champs recopiés ensuite dans les emails transactionnels envoyés par la boutique.
 */
final class InputRules
{
    /** Lettres Unicode, espaces, apostrophes (' et ’), traits d'union et points : ni chiffres, ni @, ni retours ligne. */
    public const NAME_PATTERN = '/^[\p{L}\p{M}][\p{L}\p{M} \'’.\-]*$/uD';
    public const NAME_MESSAGE = 'Ce champ ne peut contenir que des lettres, espaces, apostrophes, traits d\'union et points.';

    /**
     * Adresse postale belge : lettres, chiffres, espaces et « / , . - ' ’ ° ». Le jeu de caractères exclut déjà
     * « : », « @ », « < » et « > » ; la préassertion refuse en plus « www. » et un nom de domaine nu (« abc.com »).
     */
    public const ADDRESS_PATTERN = '/^(?!.*(?:www\.|\p{L}{2}\.\p{L}{2}))[\p{L}\p{M}\p{N}][\p{L}\p{M}\p{N} \'’.,\/°\-]*$/uiD';
    public const ADDRESS_MESSAGE = 'Ce champ ne peut contenir ni lien, ni adresse email, ni balise (lettres, chiffres, espaces et / , . - \' uniquement).';
}
