<?php
declare(strict_types=1);

require_once __DIR__ . '/../models/Bead.php';

use PDO;

class BeadApiController
{
    private Bead $bead;

    public function __construct(PDO $db)
    {
        $this->bead = new Bead($db);
    }

    public function addBeadController(array $request, ?array $files = null)
    {
        $image = $files['image'] ?? null;
        return $this->bead->add($request, $image);
    }

    public function updateBeadController(int $id, array $request, ?array $files = null)
    {
        $image = $files['image'] ?? null;
        return $this->bead->update($id, $request, $image);
    }

    public function getAllBeadsController()
    {
        return $this->bead->all();
    }

    public function deleteBeadController(int $id)
    {
        return $this->bead->delete($id);
    }
}
