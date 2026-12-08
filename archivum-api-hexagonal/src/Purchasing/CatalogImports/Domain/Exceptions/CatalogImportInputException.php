<?php

declare(strict_types=1);

namespace Src\Purchasing\CatalogImports\Domain\Exceptions;

use Src\Shared\Domain\Exceptions\InvalidValueException;

final class CatalogImportInputException extends InvalidValueException
{
    /**
     * @param  array<string, string>  $errors  Fields and their translation keys.
     */
    public static function fields(array $errors): self
    {
        return new self('purchasing.catalog_import.invalid_input', $errors);
    }

    public static function invalidSheet(string $message = 'invalid_file'): self
    {
        return self::fields(['archivo' => 'purchasing.catalog_import.'.$message]);
    }
}
