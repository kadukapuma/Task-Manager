<?php

namespace App\Http\Controllers;

use App\Models\ClientRequest;
use App\Models\Customer;
use App\Models\Task;
use Illuminate\Http\Request;

/**
 * Endpoints a client site (e.g. HP Kreethya) calls with its X-Api-Key to
 * submit help-desk requests and follow their progress. Everything is
 * scoped to the customer the key belongs to.
 */
class IntegrationRequestController extends Controller
{
    /**
     * The allowed values, so the client's form always matches what the
     * task manager accepts.
     */
    public function meta()
    {
        return $this->ok([
            'task_types' => Task::TASK_TYPES,
            'priorities' => Task::PRIORITIES,
        ]);
    }

    public function index(Request $request)
    {
        $requests = $this->customer($request)->clientRequests()
            ->with('task')
            ->withCount('attachments')
            ->latest()
            ->limit(200)
            ->get()
            ->map(fn (ClientRequest $clientRequest) => $this->present($clientRequest));

        return $this->ok($requests);
    }

    public function show(Request $request, int $id)
    {
        $clientRequest = $this->customer($request)->clientRequests()
            ->with('task')
            ->withCount('attachments')
            ->findOrFail($id);

        return $this->ok($this->present($clientRequest));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'task_type' => ['required', 'in:'.implode(',', Task::TASK_TYPES)],
            'priority' => ['nullable', 'in:'.implode(',', Task::PRIORITIES)],
            'description' => ['required', 'string', 'max:10000'],
            'requester_name' => ['required', 'string', 'max:255'],
            'requester_email' => ['nullable', 'email', 'max:255'],
            'requester_phone' => ['nullable', 'string', 'max:50'],
            'page_url' => ['nullable', 'string', 'max:500'],
            'files' => ['nullable', 'array', 'max:5'],
            'files.*' => ['file', 'mimes:jpg,jpeg,png,gif,webp,pdf', 'max:10240'],
        ]);

        $clientRequest = $this->customer($request)->clientRequests()->create([
            ...collect($data)->except('files')->all(),
            'priority' => $data['priority'] ?? 'Normal',
            'status' => 'Pending',
        ]);

        foreach ($request->file('files', []) as $file) {
            $clientRequest->attachments()->create([
                'original_name' => $file->getClientOriginalName(),
                'path' => $file->store("client-requests/{$clientRequest->id}", 'local'),
                'mime_type' => $file->getMimeType(),
                'size' => $file->getSize(),
            ]);
        }

        $clientRequest->load('task')->loadCount('attachments');

        return $this->ok($this->present($clientRequest), 'Request submitted.', 201);
    }

    private function customer(Request $request): Customer
    {
        return $request->attributes->get('client_customer');
    }

    private function present(ClientRequest $clientRequest): array
    {
        return [
            'id' => $clientRequest->id,
            'title' => $clientRequest->title,
            'task_type' => $clientRequest->task_type,
            'priority' => $clientRequest->priority,
            'description' => $clientRequest->description,
            'requester_name' => $clientRequest->requester_name,
            'status' => $clientRequest->status,
            'progress' => $clientRequest->progressLabel(),
            'rejection_reason' => $clientRequest->rejection_reason,
            'task_number' => $clientRequest->task_id,
            'attachments_count' => $clientRequest->attachments_count,
            'created_at' => $clientRequest->created_at,
            'reviewed_at' => $clientRequest->reviewed_at,
            'completed_at' => $clientRequest->task?->completed_at,
        ];
    }
}
