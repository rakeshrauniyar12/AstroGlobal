<?php
declare(strict_types=1);

require_once __DIR__ . '/../models/Slider.php'; // model class that implements add/update/etc. Adjust class/file name as needed.

use PDO;

class SlidersApiController
{
    private SlidersController $sliders; // or Slider (adjust to your model class)

    public function __construct(PDO $db)
    {
        // Ensure the required class in models/Slider.php exposes add, update, delete, getAll, getById
        $this->sliders = new SlidersController($db); // change to new Slider($db) if your model class is named Slider
    }

    // Create slider
    // Expects:
    //  - fields in $request (title?, description?, btn?)
    //  - files in $files with key:
    //      image => single File (required)
    public function addSliderController(array $request, ?array $files = null)
    {
        $image = $files['image'] ?? null; // single file input "image"
        // Underlying model should validate MIME via finfo_file and move with move_uploaded_file from $_FILES temp path
        // and must be invoked after a multipart/form-data POST as per PHP upload handling
        return $this->sliders->add($request, $image); // keep signature aligned with your model
    }

    // Update slider (by id), partial fields allowed
    // Same file shape as add; pass only provided file to replace image
    public function updateSliderController(int $id, array $request, ?array $files = null)
    {
        $image = $files['image'] ?? null;
        return $this->sliders->update($id, $request, $image);
    }

    // Delete slider
    public function deleteSliderController(int $id)
    {
        return $this->sliders->delete($id);
    }

    // Get all sliders
    public function getAllSlidersController()
    {
        return $this->sliders->getAll();
    }

    // Get slider by ID
    public function getSliderByIdController(int $id)
    {
        return $this->sliders->getById($id);
    }
}
