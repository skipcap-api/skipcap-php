<?php

declare(strict_types=1);

namespace SkipCap;

/**
 * Challenge inputs supplied by your client for Akamai Web payload generation.
 *
 * `$abck`, `$bmsz`, `$sbsdO` and `$uuid` distinguish `null` (omitted) from `''`
 * (explicitly sent empty string to signal removal).
 */
final readonly class AkamaiMaterial
{
    public string $family;
    /** @var list<AkamaiScriptUnit>|null */
    public ?array $scriptUnits;
    /** @var list<AkamaiXhrOverride>|null */
    public ?array $xhrOverrides;

    /**
     * @param list<AkamaiScriptUnit>|null  $scriptUnits
     * @param list<AkamaiXhrOverride>|null $xhrOverrides
     */
    public function __construct(
        string $family,
        public ?string $profile = null,
        public ?string $scriptUrl = null,
        public ?string $clientIp = null,
        #[\SensitiveParameter] public ?string $abck = null,
        #[\SensitiveParameter] public ?string $bmsz = null,
        #[\SensitiveParameter] public ?string $sbsdO = null,
        #[\SensitiveParameter] public ?string $uuid = null,
        #[\SensitiveParameter] public ?string $script = null,
        public ?string $scriptHash = null,
        #[\SensitiveParameter] public ?string $context = null,
        ?array $scriptUnits = null,
        ?array $xhrOverrides = null,
        #[\SensitiveParameter] public ?AkamaiSecCptChallenge $secCptChallenge = null,
        #[\SensitiveParameter] public ?string $secCptCookie = null,
        public ?int $timerTicks = null,
        public ?int $mouseRounds = null,
        public ?int $interactionRounds = null,
        public ?bool $captureAuxXhr = null,
        public ?bool $emitJudgeProbe = null,
    ) {
        $trimmedFamily = trim($family);
        if ($trimmedFamily === '') {
            throw new \InvalidArgumentException('material family must not be empty');
        }
        $this->family = $trimmedFamily;
        foreach (['timerTicks' => $timerTicks, 'mouseRounds' => $mouseRounds, 'interactionRounds' => $interactionRounds] as $name => $val) {
            if ($val !== null && $val < 0) {
                throw new \InvalidArgumentException("material {$name} must not be negative");
            }
        }
        if ($scriptUnits !== null) {
            if (count($scriptUnits) > 32) {
                throw new \InvalidArgumentException('material scriptUnits allows at most 32 items');
            }
            $this->scriptUnits = $scriptUnits;
        } else {
            $this->scriptUnits = null;
        }
        if ($xhrOverrides !== null) {
            if (count($xhrOverrides) > 32) {
                throw new \InvalidArgumentException('material xhrOverrides allows at most 32 items');
            }
            $this->xhrOverrides = $xhrOverrides;
        } else {
            $this->xhrOverrides = null;
        }
        if ($this->family === 'sec_cpt' && ($secCptChallenge === null || self::trimmed($secCptCookie) === null)) {
            throw new \InvalidArgumentException('sec_cpt requires secCptChallenge and secCptCookie');
        }
    }

    /** @internal */
    public function hasOneShotParams(): bool
    {
        return self::trimmed($this->context) !== null || $this->secCptChallenge !== null;
    }

    /** @return array<string, mixed> */
    public function body(): array
    {
        $units = $this->scriptUnits !== null && $this->scriptUnits !== []
            ? array_map(static fn (AkamaiScriptUnit $u): array => $u->body(), $this->scriptUnits)
            : null;
        $overrides = $this->xhrOverrides !== null && $this->xhrOverrides !== []
            ? array_map(static fn (AkamaiXhrOverride $o): array => $o->body(), $this->xhrOverrides)
            : null;

        return array_filter([
            'family' => $this->family,
            'profile' => self::trimmed($this->profile),
            'script_url' => self::trimmed($this->scriptUrl),
            'client_ip' => self::trimmed($this->clientIp),
            'abck' => $this->abck,
            'bmsz' => $this->bmsz,
            'sbsd_o' => $this->sbsdO,
            'uuid' => $this->uuid,
            'script' => $this->script,
            'script_hash' => self::trimmed($this->scriptHash),
            'context' => self::trimmed($this->context),
            'script_units' => $units,
            'xhr_overrides' => $overrides,
            'sec_cpt_challenge' => $this->secCptChallenge?->body(),
            'sec_cpt_cookie' => self::trimmed($this->secCptCookie),
            'timer_ticks' => $this->timerTicks,
            'mouse_rounds' => $this->mouseRounds,
            'interaction_rounds' => $this->interactionRounds,
            'capture_aux_xhr' => $this->captureAuxXhr,
            'emit_judge_probe' => $this->emitJudgeProbe,
        ], static fn (mixed $v): bool => $v !== null);
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return [
            'family' => $this->family,
            'profile' => $this->profile,
            'scriptUrl' => $this->scriptUrl,
            'clientIp' => $this->clientIp,
            'abck' => $this->abck !== null ? '[redacted]' : null,
            'bmsz' => $this->bmsz !== null ? '[redacted]' : null,
            'sbsdO' => $this->sbsdO !== null ? '[redacted]' : null,
            'uuid' => $this->uuid !== null ? '[redacted]' : null,
            'script' => $this->script !== null ? '[redacted]' : null,
            'scriptHash' => $this->scriptHash,
            'context' => $this->context !== null ? '[redacted]' : null,
            'scriptUnitsCount' => $this->scriptUnits === null ? 0 : count($this->scriptUnits),
            'xhrOverridesCount' => $this->xhrOverrides === null ? 0 : count($this->xhrOverrides),
            'secCptCookie' => $this->secCptCookie !== null ? '[redacted]' : null,
        ];
    }

    private static function trimmed(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
