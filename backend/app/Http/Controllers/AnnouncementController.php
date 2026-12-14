<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AnnouncementController extends Controller
{
    public function index()
    {
        return $this->ok(Announcement::with(['author:id,name', 'customer:id,name'])->latest('id')->get());
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:10000'],
            'audience' => ['required', Rule::in(['all', 'site'])],
            'customer_id' => ['required_if:audience,site', 'prohibited_if:audience,all', 'nullable', 'integer',
                Rule::exists('customers', 'id')->where('active', true)],
        ]);

        $announcement = Announcement::create([
            'title' => $data['title'],
            'message' => $data['message'],
            'customer_id' => $data['customer_id'] ?? null,
            'author_id' => $request->user()->id,
        ]);

        return $this->ok($announcement->load(['author:id,name', 'customer:id,name']), 'Announcement published.', 201);
    }

    public function feed(Request $request)
    {
        $customer = $request->attributes->get('client_customer');
        return $this->ok([
            'site_id' => $customer->id,
            'items' => Announcement::whereNull('customer_id')->orWhere('customer_id', $customer->id)
                ->latest('id')->get(['id', 'title', 'message', 'created_at']),
        ]);
    }
}
