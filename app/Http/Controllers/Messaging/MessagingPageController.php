<?php

namespace App\Http\Controllers\Messaging;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class MessagingPageController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('messaging/index');
    }

    public function show(Request $request, Conversation $conversation): Response
    {
        Gate::authorize('view', $conversation);

        return Inertia::render('messaging/show', [
            'conversationId' => $conversation->getKey(),
        ]);
    }
}
