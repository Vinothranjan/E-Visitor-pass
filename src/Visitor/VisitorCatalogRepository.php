<?php
declare(strict_types=1);

namespace Cvms\Visitor;

use Cvms\Core\Database;
use PDO;

/**
 * Loads configurable visitor categories, visit purposes, and permitted document types (M-2..M-5).
 */
final class VisitorCatalogRepository
{
    public function __construct(private Database $db)
    {
    }

    public function getActiveCategories(): array
    {
        return $this->db->pdo()
            ->query('SELECT * FROM visitor_categories WHERE is_active = TRUE ORDER BY sort_order ASC, category_id ASC')
            ->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findCategoryByCode(string $code): ?array
    {
        $stmt = $this->db->pdo()->prepare('SELECT * FROM visitor_categories WHERE category_code = :c AND is_active = TRUE');
        $stmt->execute([':c' => $code]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function getPurposesForGroup(string $group): array
    {
        $stmt = $this->db->pdo()->prepare(
            "SELECT * FROM visit_purposes WHERE is_active = TRUE AND (applicable_group = :grp OR applicable_group = 'BOTH') ORDER BY purpose_id ASC"
        );
        $stmt->execute([':grp' => $group]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findPurposeByCode(string $code): ?array
    {
        $stmt = $this->db->pdo()->prepare('SELECT * FROM visit_purposes WHERE purpose_code = :c AND is_active = TRUE');
        $stmt->execute([':c' => $code]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function getVisitorDocumentTypes(): array
    {
        return $this->db->pdo()
            ->query("SELECT * FROM document_types WHERE is_active = TRUE AND doc_scope IN ('VISITOR','ANY') ORDER BY doc_type_id ASC")
            ->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findDocumentTypeByCode(string $code): ?array
    {
        $stmt = $this->db->pdo()->prepare("SELECT * FROM document_types WHERE doc_type_code = :c AND is_active = TRUE AND doc_scope IN ('VISITOR','ANY')");
        $stmt->execute([':c' => $code]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }
}
