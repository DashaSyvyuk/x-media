<?php

namespace App\Entity;

use App\Repository\CrmProjectCredentialRepository;
use App\Traits\DateStorageTrait;
use DateTime;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Table(name: 'crm_project_credentials')]
#[ORM\Entity(repositoryClass: CrmProjectCredentialRepository::class)]
#[ORM\HasLifecycleCallbacks]
class CrmProjectCredential
{
    use DateStorageTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer', options: ['unsigned' => true])]
    private int $id = 0;

    #[ORM\ManyToOne(targetEntity: CrmProject::class, inversedBy: 'credentials')]
    #[ORM\JoinColumn(name: 'project_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private ?CrmProject $project = null;

    #[ORM\Column(type: 'string', length: 255)]
    private string $title = '';

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $login = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $secret = null;

    #[ORM\Column(type: 'string', length: 500, nullable: true)]
    private ?string $url = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $notes = null;

    #[ORM\Column(type: 'integer', options: ['unsigned' => true, 'default' => 0])]
    private int $position = 0;

    #[ORM\Column(type: 'datetime')]
    public DateTime $createdAt;

    #[ORM\Column(type: 'datetime')]
    public DateTime $updatedAt;

    public function getId(): int
    {
        return $this->id;
    }

    public function getProject(): ?CrmProject
    {
        return $this->project;
    }

    public function setProject(?CrmProject $project): void
    {
        $this->project = $project;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): void
    {
        $this->title = trim($title);
    }

    public function getLogin(): ?string
    {
        return $this->login;
    }

    public function setLogin(?string $login): void
    {
        $login = $login !== null ? trim($login) : null;
        $this->login = $login !== '' ? $login : null;
    }

    public function getSecret(): ?string
    {
        return $this->secret;
    }

    public function setSecret(?string $secret): void
    {
        $secret = $secret !== null ? trim($secret) : null;
        $this->secret = $secret !== '' ? $secret : null;
    }

    public function getUrl(): ?string
    {
        return $this->url;
    }

    public function setUrl(?string $url): void
    {
        $url = $url !== null ? trim($url) : null;
        $this->url = $url !== '' ? $url : null;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): void
    {
        $notes = $notes !== null ? trim($notes) : null;
        $this->notes = $notes !== '' ? $notes : null;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): void
    {
        $this->position = max(0, $position);
    }

    public function getClipboardText(): string
    {
        $lines = [$this->title];
        if ($this->url) {
            $lines[] = $this->url;
        }
        if ($this->login) {
            $lines[] = 'Логін: ' . $this->login;
        }
        if ($this->secret) {
            $lines[] = 'Пароль: ' . $this->secret;
        }
        if ($this->notes) {
            $lines[] = $this->notes;
        }

        return implode("\n", $lines);
    }
}
