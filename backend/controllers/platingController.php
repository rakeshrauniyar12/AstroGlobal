<?php
declare(strict_types=1);

require_once __DIR__ . '/../models/Plating.php';

use PDO;

class PlatingApiController
{
    private Plating $plating;

    public function __construct(PDO $db)
    {
        $this->Plating = new Plating($db);
    }

    public function addPlatingController(array $request, ?array $files = null)
    {
        $image = $files['image'] ?? null;
        return $this->plating->add($request, $image);
    }

    public function updatePlatingController(int $id, array $request, ?array $files = null)
    {
        $image = $files['image'] ?? null;
        return $this->plating->update($id, $request, $image);
    }

    public function getAllPlatingsController()
    {
        return $this->plating->all();
    }

    public function deletePlatingController(int $id)
    {
        return $this->plating->delete($id);
    }
}
