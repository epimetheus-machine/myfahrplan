<?php

namespace App\Entity;

use App\Repository\TalkChangeRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * A change to a talk found by a schedule import. The basis for change
 * notifications; not recorded for the first import of a conference.
 */
#[ORM\Entity(repositoryClass: TalkChangeRepository::class)]
#[ORM\Index(columns: ['talk_id', 'created_at'])]
class TalkChange
{
    /** Long fields: only the fact that they changed is recorded, not the text. */
    public const array FIELDS_WITHOUT_VALUES = ['abstract', 'description'];

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Talk $talk;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'schedule_import_id', nullable: false, onDelete: 'CASCADE')]
    private ScheduleImport $import;

    #[ORM\Column(length: 20, enumType: TalkChangeType::class)]
    private TalkChangeType $type;

    /** @var array<string, array{old: mixed, new: mixed}|null> changed fields; null for fields without values */
    #[ORM\Column(type: Types::JSON)]
    private array $fields;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /**
     * @param array<string, array{old: mixed, new: mixed}|null> $fields
     */
    public function __construct(Talk $talk, ScheduleImport $import, TalkChangeType $type, array $fields, \DateTimeImmutable $createdAt)
    {
        $this->id = Uuid::v7();
        $this->talk = $talk;
        $this->import = $import;
        $this->type = $type;
        $this->fields = $fields;
        $this->createdAt = $createdAt;
    }

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     *
     * @return array<string, array{old: mixed, new: mixed}|null>
     */
    public static function diff(array $before, array $after): array
    {
        $fields = [];
        foreach ($after as $field => $new) {
            $old = $before[$field] ?? null;
            if ($old === $new) {
                continue;
            }

            $fields[$field] = \in_array($field, self::FIELDS_WITHOUT_VALUES, true) ? null : ['old' => $old, 'new' => $new];
        }

        return $fields;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getTalk(): Talk
    {
        return $this->talk;
    }

    public function getImport(): ScheduleImport
    {
        return $this->import;
    }

    public function getType(): TalkChangeType
    {
        return $this->type;
    }

    /**
     * @return array<string, array{old: mixed, new: mixed}|null>
     */
    public function getFields(): array
    {
        return $this->fields;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
