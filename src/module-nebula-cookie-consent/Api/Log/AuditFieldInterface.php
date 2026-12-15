<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Api\Log;

/**
 * One extra column of the consent log, contributed by another module (the Pro edition adds the
 * banner source and the text version). Register an implementation in the `auditFields` argument
 * of `Nebula\CookieConsent\Model\Log\Payload`; that module's db_schema adds the column.
 *
 * Free registers none, so the log and the accepted body stay exactly as they are without one.
 * The column name may not point at a person (ConsentLog::PERSONAL_DATA_PATTERN).
 */
interface AuditFieldInterface
{
    /**
     * Column in `nebula_consent_log` the value is written to.
     *
     * @return string
     */
    public function getColumn(): string;

    /**
     * Key the storefront posts the value under, or null when the server resolves it alone.
     * A declared key is optional in the body, so a page cached before the module was enabled
     * still logs.
     *
     * @return string|null
     */
    public function getBodyKey(): ?string;

    /**
     * Whether the posted value is acceptable. A false answer refuses the whole body.
     *
     * @param mixed $value The posted value, or null when the key is absent or not declared
     * @return bool
     */
    public function isValid(mixed $value): bool;

    /**
     * The value to store for an accepted body.
     *
     * @param mixed $value The posted value, or null when the key is absent or not declared
     * @param int $storeId Store view the choice was saved on
     * @return string|int|null
     */
    public function resolve(mixed $value, int $storeId): string|int|null;
}
