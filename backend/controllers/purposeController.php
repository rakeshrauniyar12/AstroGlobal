<?php
declare(strict_types=1);

require_once __DIR__ . '/../models/Purpose.php'; // model that does DB + upload work

use PDO;

class PurposeApiController
{
    private Purpose $purpose;

    public function __construct(PDO $db)
    {
        $this->purpose = new Purpose($db);
    }

    // Create purpose
    public function addPurposeController(array $request, ?array $files = null)
    {
        $image = $files['image'] ?? null;               // pass File (or null) down to model
        return $this->purpose->add($request, $image);   // model returns array/status
    }

    // Update purpose
    public function updatePurposeController(int $id, array $request, ?array $files = null)
    {
        $image = $files['image'] ?? null;
        return $this->purpose->update($id, $request, $image);
    }

    // List purposes
    public function getAllPurposesController()
    {
        return $this->purpose->all();
    }

    // Delete purpose
    public function deletePurposeController(int $id)
    {
        return $this->purpose->delete($id);
    }
}
