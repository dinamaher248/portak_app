<?php

declare(strict_types=1);

namespace Tests\Feature\Imports;

use Tests\Feature\Authz\AuthzTestCase;
use Tests\Support\BuildsShipments;
use Tests\Support\RunsImportPaths;
use Tests\Support\RunsLogisticsJourney;

/** Step 09: Path 1 (China Partner sourcing) and Path 2 (Bill of Lading + tracking) through the real HTTP API. */
final class ImportPathsFlowTest extends AuthzTestCase
{
    use BuildsShipments;
    use RunsImportPaths;
    use RunsLogisticsJourney;

    protected function setUp(): void
    {
        parent::setUp();
        $this->liveImportCatalogue();
        \Illuminate\Support\Facades\Storage::fake('portak_files');
        config(['portak_files.disk' => 'portak_files']);
    }

    public function test_path_1_new_importer_with_a_china_partner(): void
    {
        $this->path1Journey($this->importParties(), $this->customerToken(), $this->staffToken('operations'), $this->customerToken());
    }

    public function test_path_2_already_shipped_with_a_bill_of_lading_and_tracking(): void
    {
        $this->path2Journey($this->importParties(), $this->customerToken(), $this->staffToken('operations'), $this->customerToken());
    }
}
