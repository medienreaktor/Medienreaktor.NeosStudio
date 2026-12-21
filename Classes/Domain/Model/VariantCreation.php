<?php

declare(strict_types=1);

namespace Medienreaktor\NeosStudio\Domain\Model;

/**
 * How content that falls back from another dimension ("shines through") gets
 * a variant of its own in the viewed one - the variantCreation setting.
 */
enum VariantCreation: string
{
    /**
     * Fallback content is marked in the preview and stays read-only until the
     * editor creates its variant with the "Create variant" button.
     */
    case EXPLICIT = 'explicit';

    /**
     * Fallback content is edited like any other: the first edit creates the
     * node's variant, as the classic Neos UI does.
     */
    case ON_EDIT = 'onEdit';

    /**
     * The setting's value; absent means the default, a value that is none of
     * the cases is an error.
     */
    public static function fromSetting(?string $setting): self
    {
        return $setting === null ? self::EXPLICIT : self::from($setting);
    }
}
