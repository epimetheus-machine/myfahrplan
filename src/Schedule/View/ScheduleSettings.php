<?php

namespace App\Schedule\View;

use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;

/**
 * How the schedule is shown, whatever talks the filter chooses: as a list,
 * timeline or Fahrplan, which way time runs on the timeline, and whether only
 * the main stages are shown.
 *
 * The user's last choice is kept in cookies, so on this device, and applies to
 * every link to a schedule. Only the controls on the page change it (see
 * remember()). A link can ask for a setting in its query, e.g. view=timeline:
 * that applies to the page and the links on it, and changes no choice.
 */
final readonly class ScheduleSettings
{
    public const string VIEW = 'view';
    public const string AXES = 'axes';
    public const string STAGES = 'stages';

    /** The values of each setting, the default first. */
    private const array VALUES = [
        self::VIEW => ['list', 'timeline', 'fahrplan'],
        self::AXES => ['rooms', 'time'],
        self::STAGES => ['main', 'all'],
    ];

    /**
     * @param array<string, string> $chosen the user's last choices
     * @param array<string, string> $linked what the query asks for instead
     */
    private function __construct(
        private array $chosen,
        private array $linked,
    ) {
    }

    /**
     * Invalid values are ignored.
     */
    public static function fromRequest(Request $request): self
    {
        $chosen = [];
        $linked = [];
        foreach (self::VALUES as $name => $values) {
            $cookie = $request->cookies->get(self::cookieName($name));
            if (\in_array($cookie, $values, true)) {
                $chosen[$name] = $cookie;
            }
            $value = $request->query->get($name);
            if (\in_array($value, $values, true)) {
                $linked[$name] = $value;
            }
        }

        return new self($chosen, $linked);
    }

    /**
     * The same, but with the default view unless the query asks for another.
     */
    public function withDefaultView(): self
    {
        return new self(array_diff_key($this->chosen, [self::VIEW => true]), $this->linked);
    }

    public function view(): string
    {
        return $this->get(self::VIEW);
    }

    /**
     * Whether time runs across the timeline, instead of the rooms.
     */
    public function isTimeAcross(): bool
    {
        return 'timeline' === $this->view() && 'time' === $this->get(self::AXES);
    }

    public function isMainStagesOnly(): bool
    {
        return 'main' === $this->get(self::STAGES);
    }

    /**
     * What the query asked for, for the links on the page to keep.
     *
     * @return array<string, string>
     */
    public function toQuery(): array
    {
        return $this->linked;
    }

    /**
     * All settings, for a link to this page as it is, whatever is chosen later.
     *
     * @return array<string, string>
     */
    public function toFullQuery(): array
    {
        $query = [];
        foreach (array_keys(self::VALUES) as $name) {
            $query[$name] = $this->get($name);
        }

        return $query;
    }

    /**
     * The cookie that keeps the setting the query asks for as the user's
     * choice, or null if it has no such setting.
     *
     * @param string $path where the choice applies
     */
    public function remember(string $name, string $path): ?Cookie
    {
        // As long as browsers keep it: like the theme, it is a choice for this device.
        return isset($this->linked[$name]) ? Cookie::create(self::cookieName($name), $this->linked[$name], '+1 year', $path) : null;
    }

    private function get(string $name): string
    {
        return $this->linked[$name] ?? $this->chosen[$name] ?? self::VALUES[$name][0];
    }

    private static function cookieName(string $name): string
    {
        return 'schedule_'.$name;
    }
}
