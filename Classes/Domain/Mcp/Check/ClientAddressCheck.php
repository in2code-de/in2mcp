<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Mcp\Check;

use In2code\In2mcp\Domain\Model\CheckResult;
use In2code\In2mcp\Domain\Model\CheckStatus;
use In2code\In2mcp\Domain\Service\ConfigurationService;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * An address has to pass two lists: the one of in2mcp and the one of the backend, which the core checks first
 */
readonly class ClientAddressCheck implements CheckInterface
{
    private const TITLE = 'Client addresses';
    private const EVERY_ADDRESS = '*';
    private const IPV4_PARTS = 4;

    public function __construct(private ConfigurationService $configurationService)
    {
    }

    public function check(): CheckResult
    {
        $addresses = $this->configurationService->getMcpServerAllowedIps();
        $isUnrestricted = $addresses === [] || in_array(self::EVERY_ADDRESS, $addresses, true);
        $backendAddresses = trim((string)($GLOBALS['TYPO3_CONF_VARS']['BE']['IPmaskList'] ?? ''));
        $isBackendRestricted = $backendAddresses !== '' && $backendAddresses !== self::EVERY_ADDRESS;
        $invalidAddresses = $isUnrestricted ? [] : array_filter(
            $addresses,
            fn (string $address): bool => GeneralUtility::validIP($this->getFirstAddress($address)) === false
        );
        $refusedAddresses = $isUnrestricted || $isBackendRestricted === false ? [] : array_filter(
            $addresses,
            fn (string $address): bool => GeneralUtility::cmpIP(
                $this->getFirstAddress($address),
                $backendAddresses
            ) === false
        );

        return match (true) {
            $invalidAddresses !== [] => $this->getResult(
                CheckStatus::Error,
                'The setting "mcpServerAllowedIps" holds "' . implode('", "', $invalidAddresses) . '", which is no ip'
                . ' address or range and never matches a client.'
            ),
            $isUnrestricted && $isBackendRestricted => $this->getResult(
                CheckStatus::Warning,
                'Every address is allowed by "mcpServerAllowedIps", but [BE][IPmaskList] only lets ' . $backendAddresses
                . ' into the backend, which includes the endpoint.'
            ),
            $refusedAddresses !== [] => $this->getResult(
                CheckStatus::Warning,
                implode(', ', $refusedAddresses) . ' is not in [BE][IPmaskList], so TYPO3 refuses these clients before'
                . ' "mcpServerAllowedIps" is looked at. Add the addresses there, too.'
            ),
            $isUnrestricted => $this->getResult(CheckStatus::Ok, 'Every address may connect'),
            default => $this->getResult(
                CheckStatus::Ok,
                'Allowed are ' . implode(', ', $addresses) . '. Behind a proxy this needs [SYS][reverseProxyIP].'
            ),
        };
    }

    // The first address of "192.168.0.0/24", "192.168.*.*" or "192.168.*"
    private function getFirstAddress(string $range): string
    {
        $address = str_replace(self::EVERY_ADDRESS, '0', explode('/', $range)[0]);
        $isIpV4Range = str_contains($range, self::EVERY_ADDRESS) && str_contains($address, ':') === false;
        return $isIpV4Range
            ? implode('.', array_pad(explode('.', $address), self::IPV4_PARTS, '0'))
            : $address;
    }

    private function getResult(CheckStatus $status, string $message): CheckResult
    {
        return new CheckResult($status, self::TITLE, $message);
    }
}
