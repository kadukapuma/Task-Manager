<?php

namespace App\Http\Controllers;

use App\Models\ClientRequest;
use App\Models\ClientRequestAttachment;
use App\Models\Customer;
use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * The admin's inbox of help-desk requests from client sites. Accepting a
 * request turns it into a real Task; rejecting it sends the reason back to
 * the client.
 */
class ClientRequestController extends Controller
{
    public function index(Request $request)
    {
        $requests = ClientRequest::with('customer', 'reviewer', 'task.assignedStaff', 'attachments')
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->when($request->query('customer_id'), fn ($q, $customerId) => $q->where('customer_id', $customerId))
            ->latest()
            ->limit(500)
            ->get();

        return $this->ok($requests);
    }

    public function pendingCount()
    {
        return $this->ok(['count' => ClientRequest::where('status', 'Pending')->count()]);
    }

    public function accept(Request $request, ClientRequest $clientRequest)
    {
        $this->ensurePending($clientRequest);

        // The admin can adjust the request's fields before it becomes a task.
        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:255'],
            'task_type' => ['nullable', 'in:'.implode(',', Task::TASK_TYPES)],
            'priority' => ['nullable', 'in:'.implode(',', Task::PRIORITIES)],
            'description' => ['nullable', 'string'],
            'assigned_staff_id' => ['nullable', 'exists:users,id'],
            'estimated_minutes' => ['nullable', 'integer', 'min:0'],
            'due_date' => ['nullable', 'date'],
        ]);

        $task = DB::transaction(function () use ($request, $clientRequest, $data) {
            // Re-check under a row lock so two admins accepting at the same
            // moment can't create the task twice.
            $this->ensurePending(ClientRequest::lockForUpdate()->findOrFail($clientRequest->id));

            $task = Task::create([
                'title' => $data['title'] ?? $clientRequest->title,
                'task_type' => $data['task_type'] ?? $clientRequest->task_type,
                'priority' => $data['priority'] ?? $clientRequest->priority,
                'description' => $data['description'] ?? $clientRequest->description,
                'customer_id' => $clientRequest->customer_id,
                'assigned_staff_id' => $data['assigned_staff_id'] ?? null,
                'estimated_minutes' => $data['estimated_minutes'] ?? null,
                'due_date' => $data['due_date'] ?? null,
                'created_by' => $request->user()->id,
                'status' => 'Pending',
            ]);

            foreach ($clientRequest->attachments as $attachment) {
                $path = "tasks/{$task->id}/".basename($attachment->path);
                Storage::disk('local')->copy($attachment->path, $path);

                $task->attachments()->create([
                    'uploaded_by' => $request->user()->id,
                    'original_name' => $attachment->original_name,
                    'path' => $path,
                    'mime_type' => $attachment->mime_type,
                    'size' => $attachment->size,
                ]);
            }

            $clientRequest->update([
                'status' => 'Accepted',
                'task_id' => $task->id,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);

            return $task;
        });

        return $this->ok($this->fresh($clientRequest), "Request accepted as task #{$task->id}.");
    }

    public function reject(Request $request, ClientRequest $clientRequest)
    {
        $this->ensurePending($clientRequest);

        $data = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:2000'],
        ]);

        $clientRequest->update([
            'status' => 'Rejected',
            'rejection_reason' => $data['rejection_reason'],
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        return $this->ok($this->fresh($clientRequest), 'Request rejected.');
    }

    public function attachment(ClientRequest $clientRequest, ClientRequestAttachment $attachment)
    {
        abort_unless($attachment->client_request_id === $clientRequest->id, Response::HTTP_NOT_FOUND);

        return Storage::disk('local')->response($attachment->path, $attachment->original_name);
    }

    /**
     * Issue (or replace) the help-desk API key a client site uses. The plain
     * key is returned only in this response.
     */
    public function regenerateApiKey(Customer $customer)
    {
        return $this->ok(['api_key' => $customer->regenerateApiKey()], 'API key generated. Copy it now -- it will not be shown again.');
    }

    private function ensurePending(ClientRequest $clientRequest): void
    {
        abort_unless(
            $clientRequest->status === 'Pending',
            Response::HTTP_CONFLICT,
            'This request has already been reviewed.'
        );
    }

    private function fresh(ClientRequest $clientRequest): ClientRequest
    {
        return $clientRequest->fresh(['customer', 'reviewer', 'task.assignedStaff', 'attachments']);
    }
}
