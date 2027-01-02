<?php

declare(strict_types=1);

namespace Pluxleaf\Repositories;
use Pluxleaf\Core\Database;

class CommentRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @return list<array<string, mixed>> */
    public function forArticle(int $articleId): array
    {
        return $this->db->fetchAll(
            'SELECT * FROM ' . $this->db->table('comments') . ' WHERE article_id = ? ORDER BY created_at ASC, id ASC',
            [$articleId]
        );
    }

    public function create(int $articleId, string $authorName, ?string $email, string $body): int
    {
        $now = $this->db->nowForStorage();
        $this->db->execute(
            'INSERT INTO ' . $this->db->table('comments') . ' (article_id, author_name, author_email, body, created_at) VALUES (?, ?, ?, ?, ?)',
            [$articleId, $authorName, $email, $body, $now]
        );
        return $this->db->lastInsertId();
    }
}
