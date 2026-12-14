<?php

namespace Tests\Feature;

use App\Models\ClientRequest;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ClientRequestFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_generate_an_api_key_and_it_is_never_exposed_again(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = Customer::create(['name' => 'HP Kreethya']);

        $response = $this->actingAsUser($admin)->postJson("/api/customers/{$customer->id}/api-key");

        $response->assertOk();
        $this->assertStringStartsWith('tmk_', $response->json('data.api_key'));

        $this->actingAsUser($admin)->getJson('/api/customers')
            ->assertJsonPath('data.0.has_api_key', true)
            ->assertJsonMissingPath('data.0.api_key_hash');
    }

    public function test_staff_cannot_generate_api_keys_or_see_the_inbox(): void
    {
        $staff = User::factory()->create();
        $customer = Customer::create(['name' => 'HP Kreethya']);

        $this->actingAsUser($staff)->postJson("/api/customers/{$customer->id}/api-key")->assertForbidden();
        $this->actingAsUser($staff)->getJson('/api/client-requests')->assertForbidden();
    }

    public function test_integration_endpoints_reject_missing_or_wrong_keys(): void
    {
        $this->postJson('/api/integration/requests', [])->assertUnauthorized();
        $this->withHeader('X-Api-Key', 'tmk_wrong')->getJson('/api/integration/requests')->assertUnauthorized();

        $customer = Customer::create(['name' => 'Inactive', 'active' => false]);
        $key = $customer->regenerateApiKey();
        $this->withHeader('X-Api-Key', $key)->getJson('/api/integration/requests')->assertUnauthorized();
    }

    public function test_full_flow_submit_accept_assign_and_client_sees_progress(): void
    {
        Storage::fake('local');

        $admin = User::factory()->create(['role' => 'admin']);
        $developer = User::factory()->create();
        $customer = Customer::create(['name' => 'HP Kreethya']);
        $key = $customer->regenerateApiKey();

        $submitted = $this->withHeader('X-Api-Key', $key)->post('/api/integration/requests', [
            'title' => 'Invoice total wrong',
            'task_type' => 'Error',
            'priority' => 'Urgent',
            'description' => 'VAT is added twice on sales invoices.',
            'requester_name' => 'Nimal',
            'requester_email' => 'nimal@example.com',
            'page_url' => '/dashboard/sales',
            'files' => [UploadedFile::fake()->image('screen.png')],
        ], ['Accept' => 'application/json']);

        $submitted->assertCreated()
            ->assertJsonPath('data.progress', 'Pending Review')
            ->assertJsonPath('data.attachments_count', 1);
        $requestId = $submitted->json('data.id');

        $this->actingAsUser($admin)->getJson('/api/client-requests/pending-count')
            ->assertJsonPath('data.count', 1);

        $accepted = $this->actingAsUser($admin)->postJson("/api/client-requests/{$requestId}/accept", [
            'assigned_staff_id' => $developer->id,
        ]);

        $accepted->assertOk()->assertJsonPath('data.status', 'Accepted');
        $taskId = $accepted->json('data.task_id');

        $this->actingAsUser($developer)->getJson('/api/tasks/mine')
            ->assertJsonPath('data.0.id', $taskId)
            ->assertJsonPath('data.0.title', 'Invoice total wrong')
            ->assertJsonPath('data.0.task_type', 'Error')
            ->assertJsonPath('data.0.priority', 'Urgent')
            ->assertJsonPath('data.0.customer_id', $customer->id)
            ->assertJsonPath('data.0.description', 'VAT is added twice on sales invoices.')
            ->assertJsonPath('data.0.client_request.id', $requestId)
            ->assertJsonPath('data.0.client_request.requester_name', 'Nimal')
            ->assertJsonPath('data.0.client_request.requester_email', 'nimal@example.com')
            ->assertJsonPath('data.0.client_request.page_url', '/dashboard/sales')
            ->assertJsonMissingPath('data.0.client_request.rejection_reason')
            ->assertJsonCount(1, 'data.0.attachments');

        $this->withHeader('X-Api-Key', $key)->getJson("/api/integration/requests/{$requestId}")
            ->assertJsonPath('data.progress', 'Assigned')
            ->assertJsonPath('data.task_number', $taskId);

        $this->actingAsUser($developer)->postJson("/api/tasks/{$taskId}/start")->assertOk();
        $this->withHeader('X-Api-Key', $key)->getJson("/api/integration/requests/{$requestId}")
            ->assertJsonPath('data.progress', 'In Progress');
    }

    public function test_footer_cleanup_migration_strips_old_client_request_footers(): void
    {
        $clientRequest = $this->pendingRequest();
        $task = \App\Models\Task::create([
            'title' => 'Old task',
            'task_type' => 'Error',
            'priority' => 'Normal',
            'status' => 'Pending',
            'customer_id' => $clientRequest->customer_id,
            'description' => "Report is blank\n\n---\nClient request #{$clientRequest->id} from Nimal (nimal@example.com)\nPage: home",
        ]);
        $clientRequest->update(['status' => 'Accepted', 'task_id' => $task->id]);

        (require database_path('migrations/2026_10_23_000001_strip_client_request_footer_from_task_descriptions.php'))->up();

        $this->assertSame('Report is blank', $task->fresh()->description);
    }

    public function test_accepted_request_without_assignee_lands_in_unassigned(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $clientRequest = $this->pendingRequest();

        $this->actingAsUser($admin)->postJson("/api/client-requests/{$clientRequest->id}/accept", [
            'priority' => 'Fire',
        ])->assertOk();

        $this->actingAsUser($admin)->getJson('/api/tasks/unassigned')
            ->assertJsonPath('data.0.priority', 'Fire');
    }

    public function test_reject_requires_reason_and_reason_reaches_client(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $clientRequest = $this->pendingRequest();
        $key = $clientRequest->customer->regenerateApiKey();

        $this->actingAsUser($admin)->postJson("/api/client-requests/{$clientRequest->id}/reject")
            ->assertUnprocessable();

        $this->actingAsUser($admin)->postJson("/api/client-requests/{$clientRequest->id}/reject", [
            'rejection_reason' => 'Already fixed in the latest update.',
        ])->assertOk();

        $this->withHeader('X-Api-Key', $key)->getJson("/api/integration/requests/{$clientRequest->id}")
            ->assertJsonPath('data.progress', 'Rejected')
            ->assertJsonPath('data.rejection_reason', 'Already fixed in the latest update.');

        $this->actingAsUser($admin)->postJson("/api/client-requests/{$clientRequest->id}/accept")
            ->assertStatus(409);
    }

    public function test_client_only_sees_its_own_requests(): void
    {
        $clientRequest = $this->pendingRequest();
        $otherKey = Customer::create(['name' => 'Other client'])->regenerateApiKey();

        $this->withHeader('X-Api-Key', $otherKey)->getJson('/api/integration/requests')
            ->assertJsonCount(0, 'data');
        $this->withHeader('X-Api-Key', $otherKey)->getJson("/api/integration/requests/{$clientRequest->id}")
            ->assertNotFound();
    }

    private function pendingRequest(): ClientRequest
    {
        $customer = Customer::create(['name' => 'HP Kreethya']);

        return $customer->clientRequests()->create([
            'title' => 'Add a report',
            'task_type' => 'New',
            'priority' => 'Normal',
            'description' => 'Monthly arrears report please.',
            'requester_name' => 'Kamal',
            'status' => 'Pending',
        ]);
    }

    public function test_admin_and_staff_can_publish_global_and_site_specific_updates(): void
    {
        $site = Customer::create(['name' => 'Site A']);
        $other = Customer::create(['name' => 'Site B']);
        $siteKey = $site->regenerateApiKey();
        $otherKey = $other->regenerateApiKey();
        $payload = ['title' => 'System update', 'message' => 'Reports are available.'];
        $this->actingAsUser(User::factory()->create(['role' => 'admin']))
            ->postJson('/api/announcements', $payload + ['audience' => 'all'])->assertCreated();
        $this->actingAsUser(User::factory()->create(['role' => 'staff']))
            ->postJson('/api/announcements', $payload + ['audience' => 'site', 'customer_id' => $site->id])->assertCreated();
        $this->postJson('/api/announcements', $payload + ['audience' => 'site'])->assertUnprocessable();
        $this->postJson('/api/announcements', $payload)->assertUnprocessable();
        $this->getJson('/api/announcements')->assertJsonCount(2, 'data')->assertJsonPath('data.0.customer.id', $site->id);
        $feed = '/api/integration/announcements';
        $this->withHeader('X-Api-Key', $siteKey)->getJson($feed)->assertJsonCount(2, 'data.items');
        $this->withHeader('X-Api-Key', $otherKey)->getJson($feed)->assertJsonCount(1, 'data.items');
        $other->update(['active' => false]);
        $this->getJson($feed)->assertUnauthorized();
        $this->withHeader('X-Api-Key', 'invalid')->getJson($feed)->assertUnauthorized();
    }

    private function actingAsUser(User $user): self
    {
        $token = app(\App\Services\JwtService::class)->issueFor($user);

        return $this->withHeader('Authorization', "Bearer {$token}");
    }
}
