<?php
declare(strict_types=1);

require_once __DIR__ . '/../models/Mukhi.php';

use PDO;

class MukhiApiController
{
    private Mukhi $mukhi;

    public function __construct(PDO $db)
    {
        $this->mukhi = new Mukhi($db);
    }

    public function addMukhiController(array $request, ?array $files = null)
    {
        $image = $files['image'] ?? null;
        return $this->mukhi->add($request, $image);
    }

    public function updateMukhiController(int $id, array $request, ?array $files = null)
    {
        $image = $files['image'] ?? null;
        return $this->mukhi->update($id, $request, $image);
    }

    public function getAllMukhisController()
    {
        return $this->mukhi->all();
    }

    public function deleteMukhiController(int $id)
    {
        return $this->mukhi->delete($id);
    }
}
