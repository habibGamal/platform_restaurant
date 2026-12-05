<?php

namespace Tests\Feature\Ingestion\Handlers;

use App\Domain\Ingestion\Handlers\HandlerRegistry;
use App\Domain\Ingestion\Handlers\RawDocumentHandler;
use App\Models\Branch;
use App\Models\Organization;
use App\Models\Restaurant;
use App\Models\Warehouse\WhDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RawDocumentHandlerTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        $org = Organization::factory()->create();
        $restaurant = Restaurant::factory()->create(['organization_id' => $org->id]);
        $this->branch = Branch::factory()->create([
            'organization_id' => $org->id,
            'restaurant_id' => $restaurant->id,
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $data
     * @return array<string, mixed>
     */
    private function doc(string $type, string $uuid, int $version, string $op = 'upsert', ?array $data = null): array
    {
        return [
            'type' => $type,
            'uuid' => $uuid,
            'version' => $version,
            'op' => $op,
            'occurred_at' => '2026-12-04T11:15:00+02:00',
            'data' => $data,
        ];
    }

    public function test_registry_handles_the_raw_types(): void
    {
        $registry = new HandlerRegistry;

        foreach (['audit_log', 'revenue', 'revenue_type', 'product_group'] as $type) {
            $this->assertInstanceOf(RawDocumentHandler::class, $registry->for($type));
            $this->assertSame($type, $registry->for($type)->type());
        }
    }

    public function test_insert_stores_data_and_business_date_without_dirty_dates(): void
    {
        $handler = new RawDocumentHandler('audit_log');

        $result = $handler->handle($this->branch, $this->doc('audit_log', 'a3611e19-a2c0-0000-0000-000000000001', 5, data: [
            'business_date' => '2026-12-04',
            'action' => 'order_cancelled',
            'new_values' => ['status' => 'cancelled'],
        ]));

        $this->assertTrue($result->applied);
        $this->assertTrue($result->created);
        $this->assertSame([], $result->dirtyDates);

        $row = WhDocument::firstOrFail();
        $this->assertSame('audit_log', $row->doc_type);
        $this->assertSame('2026-12-04', $row->business_date->toDateString());
        $this->assertSame('order_cancelled', $row->data['action']);
        $this->assertSame(5, (int) $row->source_version);
    }

    public function test_version_guard_and_update(): void
    {
        $handler = new RawDocumentHandler('revenue_type');
        $uuid = 'e0000000-0000-0000-0000-000000000001';

        $handler->handle($this->branch, $this->doc('revenue_type', $uuid, 10, data: ['name' => 'أ']));

        $this->assertFalse($handler->handle($this->branch, $this->doc('revenue_type', $uuid, 10, data: ['name' => 'ب']))->applied);
        $this->assertSame('أ', WhDocument::firstOrFail()->data['name']);

        $this->assertTrue($handler->handle($this->branch, $this->doc('revenue_type', $uuid, 11, data: ['name' => 'ج']))->applied);
        $this->assertSame('ج', WhDocument::firstOrFail()->data['name']);
        $this->assertSame(1, WhDocument::count());
    }

    public function test_same_uuid_under_another_type_is_a_separate_row(): void
    {
        $uuid = 'e0000000-0000-0000-0000-000000000002';

        (new RawDocumentHandler('revenue'))->handle($this->branch, $this->doc('revenue', $uuid, 1, data: ['amount' => '5.00']));
        (new RawDocumentHandler('audit_log'))->handle($this->branch, $this->doc('audit_log', $uuid, 1, data: ['action' => 'x']));

        $this->assertSame(2, WhDocument::count());
    }

    public function test_delete_soft_deletes_and_missing_delete_is_skipped(): void
    {
        $handler = new RawDocumentHandler('product_group');
        $uuid = 'e0000000-0000-0000-0000-000000000003';

        $this->assertFalse($handler->handle($this->branch, $this->doc('product_group', $uuid, 1, 'delete'))->applied);

        $handler->handle($this->branch, $this->doc('product_group', $uuid, 2, data: ['name' => 'قميص']));
        $this->assertTrue($handler->handle($this->branch, $this->doc('product_group', $uuid, 3, 'delete'))->applied);

        $this->assertSame(0, WhDocument::count());
        $this->assertSame(1, WhDocument::withTrashed()->count());
    }
}
