<?php

namespace App\Http\Controllers\Api\V1\AI;

use App\Http\Controllers\Controller;
use App\Services\AI\AISystemPrompt;
use App\Services\AI\GeminiService;
use App\Services\AI\Tools\MentorSearchTool;
use App\Services\AI\Tools\PublicMarketplaceSearchTool;
use App\Models\User;
use App\Services\AI\Tools\StudyMaterialSearchTool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use App\Services\AI\Tools\MarketplaceSummaryTool;
use App\Services\AI\Tools\MarketplacePersonalDataTool;
use App\Services\Marketplace\MarketplaceHistoryStatusFilter;
use RuntimeException;

class AIChatController extends Controller
{
    public function __construct(
        private readonly GeminiService $geminiService,
        private readonly AISystemPrompt $systemPrompt,
        private readonly MentorSearchTool $mentorSearchTool,
        private readonly PublicMarketplaceSearchTool $publicMarketplaceSearchTool,
        private readonly StudyMaterialSearchTool $studyMaterialSearchTool,
        private readonly MarketplaceSummaryTool $marketplaceSummaryTool,
        private readonly MarketplacePersonalDataTool $marketplacePersonalDataTool,
    ) {}
    public function chat(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:8000'],
            'conversation_id' => ['nullable', 'integer'],
        ]);

        $user = $request->user();

        if (!empty($validated['conversation_id'])) {
            $conversation = $user->aiConversations()
                ->findOrFail($validated['conversation_id']);
        } else {
            $conversation = $user->aiConversations()->create([
                'title' => Str::limit(
                    $validated['message'],
                    60,
                    ''
                ),
            ]);
        }

        $history = $conversation->messages()
            ->orderByDesc('id')
            ->limit(19)
            ->get()
            ->reverse()
            ->map(fn($message) => [
                'role' => $message->role,
                'content' => $message->content,
            ])
            ->values()
            ->all();

        $userMessage = $conversation->messages()->create([
            'role' => 'user',
            'content' => $validated['message'],
        ]);

        $messages = array_merge($history, [
            [
                'role' => 'user',
                'content' => $validated['message'],
            ],
        ]);

        $systemInstruction = $this->systemPrompt->build();

        $systemInstruction .= "\n\n"
            . "CAMPUS_BRIDGE AI AGENT RULES:\n"
            . "- You are the Campus_Bridge AI assistant.\n"
            . "- Answer in Burmese by default unless the user requests another language.\n"
            . "- Use available functions when real Campus_Bridge database information is needed.\n"
            . "- Never invent database records, listing prices, mentor details, or request counts.\n"
            . "- If a function returns no results, clearly say that no matching records were found.\n"
            . "- Never ask for or guess another user's private data.\n"
            . "- Public listing search only returns listings visible through the public search tool.\n"
            . "- Use get_marketplace_summary for the signed-in user's own Marketplace counts.\n"
            . "- get_marketplace_summary accepts only a scope: my_listings, request_history, incoming_requests, sent_offers, received_offers.\n"
            . "- Use get_my_marketplace_listings for the signed-in user's listing titles, types, and listing statuses.\n"
            . "- Use get_my_marketplace_transactions for the signed-in user's request and offer details. For 'Who requested my Phone sale post?', call it with scope incoming_requests, listing_title Phone, and listing_type sale, then answer with the returned names and statuses.\n"
            . "- Match a full current listing title. In incoming_requests and received_offers, filter on the user's own target listing. In request_history, filter on the requested target. In sent_offers, filter on the user's own source listing. listing_type refers to the same listing.\n"
            . "- If a title is ambiguous, ask for a distinguishing listing type or direct the user to the history page to select the post. Never guess. If truncated is true, tell the user there are additional matches.\n"
            . "- Never ask for or accept listing IDs, request IDs, offer IDs, transaction IDs, or user IDs.\n"
            . "- The request_history scope maps to Sent Requests (outgoing Browse and Matched Requests). The incoming_requests scope maps to My Posts > Incoming Requests (requests received on the user's listings).\n"
            . "- The sent_offers scope maps to My Posts > Offers > Sent (the Sale/Donation owner offering). The received_offers scope maps to My Posts > Offers > Received (the Wanted owner receiving an offer).\n"
            . "- Never count sent offers as outgoing requests. Never mix requests and offers in one count.\n"
            . "- Waiting is a derived status (a browse request pending while its listing is reserved). The pending filter includes waiting rows. The accepted filter also includes completed rows.\n"
            . "- Never reveal private meeting URLs or confidential information.\n"
            . "- For general programming and learning questions, explain step by step.\n"
            . "\nLATEST TURN AND TUTORING RULES:\n"
            . "- Answer only the latest user request unless earlier questions are explicitly requested.\n"
            . "- Earlier messages are conversation context, not a list of tasks to answer again.\n"
            . "- If a student repeats a question, treat it as a possible sign that the earlier explanation was insufficient.\n"
            . "- Try a different explanation, analogy or example instead of copying the previous answer.\n"
            . "- When the student asks for more detail, deepen the current topic rather than repeating the introductory lesson.\n"
            . "- Example: After a programming roadmap, if the student asks what a variable is, explain variables only.\n"
            . "- Example: If the student then asks how it works, explain variable behavior, assignment and memory using suitable examples.\n"
            . "- Apply these rules to all academic subjects and platform questions.";

        try {
            $assistantContent = $this->geminiService->chatWithTools(
                $messages,
                $systemInstruction,
                $this->getFunctionDeclarations(),
                fn(string $name, array $arguments): array =>
                $this->executeTool($name, $arguments, $user)
            );
        } catch (\Throwable $exception) {
            Log::error('Campus_Bridge AI chat failed', [
                'user_id' => $user->id,
                'conversation_id' => $conversation->id,
                'error' => $exception->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'AI service is temporarily unavailable. Please try again later.',
                'conversation_id' => $conversation->id,
            ], 503);
        }

        $assistantMessage = $conversation->messages()->create([
            'role' => 'assistant',
            'content' => $assistantContent,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'AI response generated successfully.',
            'data' => [
                'conversation_id' => $conversation->id,
                'title' => $conversation->title,
                'user_message' => [
                    'id' => $userMessage->id,
                    'role' => $userMessage->role,
                    'content' => $userMessage->content,
                    'created_at' => $userMessage->created_at,
                ],
                'assistant_message' => [
                    'id' => $assistantMessage->id,
                    'role' => $assistantMessage->role,
                    'content' => $assistantMessage->content,
                    'created_at' => $assistantMessage->created_at,
                ],
            ],
        ]);
    }

    /**
     * Get conversations belonging to the authenticated user.
     */
    public function conversations(Request $request): JsonResponse
    {
        $conversations = $request->user()
            ->aiConversations()
            ->withCount('messages')
            ->orderByDesc('updated_at')
            ->paginate(15);

        return response()->json([
            'success' => true,
            'message' => 'Conversations retrieved successfully.',
            'data' => $conversations,
        ]);
    }

    /**
     * Get one conversation and its messages.
     */
    public function showConversation(
        Request $request,
        int $conversation
    ): JsonResponse {
        $conversationData = $request->user()
            ->aiConversations()
            ->with('messages')
            ->findOrFail($conversation);

        return response()->json([
            'success' => true,
            'message' => 'Conversation retrieved successfully.',
            'data' => $conversationData,
        ]);
    }

    /**
     * Functions Gemini is allowed to request.
     */
    private function getFunctionDeclarations(): array
    {
        $listingType = [
            'type' => 'STRING',
            'enum' => MarketplacePersonalDataTool::LISTING_TYPES,
            'description' => 'Optional type of the listing selected by this scope or title.',
        ];

        return [

            [
                'name' => 'browse_marketplace',
                'description' => 'Browse publicly visible Campus_Bridge Marketplace listings. Use this for general Marketplace browsing and public listing counts. Use listing_type to filter by sale, donation, or wanted when the user asks about a specific listing type.',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'listing_type' => [
                            'type' => 'STRING',
                            'enum' => ['sale', 'donation', 'wanted'],
                            'description' => 'Optional listing type filter. Omit this to browse all public listing types.',
                        ],
                    ],
                ],
            ],

            [
                'name' => 'browse_study_materials',
                'description' => 'Browse available active Study Materials in Campus_Bridge. Use this when the user asks to browse, view, or list available Study Materials.',
                'parameters' => [
                    'type' => 'OBJECT',
                ],
            ],
            [
                'name' => 'search_study_materials',
                'description' => 'Search available active Campus_Bridge Study Materials by title, filename, or subject name.',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'keyword' => [
                            'type' => 'STRING',
                            'description' => 'Study Material title, filename, or subject keyword.',
                        ],
                    ],
                    'required' => ['keyword'],
                ],
            ],
            [
                'name' => 'search_public_listings',
                'description' => 'Search publicly visible Campus_Bridge Marketplace listings by keyword and optional listing type.',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'keyword' => [
                            'type' => 'STRING',
                            'description' => 'Listing title or search keyword.',
                        ],
                        'listing_type' => [
                            'type' => 'STRING',
                            'enum' => ['sale', 'donation', 'wanted'],
                            'description' => 'Optional listing type.',
                        ],
                    ],
                    'required' => ['keyword'],
                ],
            ],

            [
                'name' => 'search_mentors',
                'description' => 'Search eligible published Campus_Bridge mentor posts by mentor name, post title, description, subject, or topic. Use a keyword describing what the user wants to learn, such as MERN, React, Java, or a mentor name.',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'keyword' => [
                            'type' => 'STRING',
                            'description' => 'Mentor name, post title, description, subject, or topic keyword.',
                        ],
                    ],
                    'required' => ['keyword'],
                ],
            ],

            [
                'name' => 'get_marketplace_summary',
                'description' => 'Read-only aggregate Marketplace statistics for the signed-in user. Support scopes: my_listings (owned listings by type and status), request_history (outgoing browse_request and matched_request), incoming_requests (browse_request and matched_request received on the user own listings), sent_offers (outgoing matched_offer), received_offers (incoming matched_offer). Returns counts only and accepts only the scope argument. Never pass IDs.',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'scope' => [
                            'type' => 'STRING',
                            'enum' => [
                                'my_listings',
                                'request_history',
                                'incoming_requests',
                                'sent_offers',
                                'received_offers',
                            ],
                            'description' => 'Which summary group to return.',
                        ],
                    ],
                    'required' => ['scope'],
                ],
            ],

            [
                'name' => 'get_my_marketplace_listings',
                'description' => 'Retrieve the signed-in user’s own Marketplace listing titles, types and listing statuses. All filters are optional.',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'listing_title' => [
                            'type' => 'STRING',
                            'description' => 'Optional full current title of the user’s own listing.',
                        ],
                        'listing_type' => $listingType,
                        'status' => [
                            'type' => 'STRING',
                            'enum' => MarketplacePersonalDataTool::LISTING_STATUSES,
                            'description' => 'Optional actual listing status.',
                        ],
                    ],
                ],
            ],
            [
                'name' => 'get_my_marketplace_transactions',
                'description' => 'Retrieve the signed-in user’s authorized Marketplace request or offer details, including counterparty names and raw and UI statuses. Use incoming_requests for who requested the user’s post.',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'scope' => [
                            'type' => 'STRING',
                            'enum' => MarketplacePersonalDataTool::TRANSACTION_SCOPES,
                        ],
                        'listing_title' => [
                            'type' => 'STRING',
                            'description' => 'Optional full current title. Use the user’s own target for incoming requests and received offers, the requested target for request history, or the user’s own source for sent offers.',
                        ],
                        'listing_type' => $listingType,
                        'status' => [
                            'type' => 'STRING',
                            'enum' => MarketplaceHistoryStatusFilter::UI_STATUSES,
                            'description' => 'Optional history filter. Waiting is derived from pending Browse on a reserved listing. Pending includes Waiting. Accepted includes Completed.',
                        ],
                    ],
                    'required' => ['scope'],
                ],
            ],

        ];
    }

    /**
     * Execute only server-allowlisted functions.
     */
    private function executeTool(
        string $name,
        array $arguments,
        User $user
    ): array {
        switch ($name) {

            case 'browse_marketplace':
                $validated = Validator::make($arguments, [
                    'listing_type' => [
                        'nullable',
                        'in:sale,donation,wanted',
                    ],
                ])->validate();

                return $this->publicMarketplaceSearchTool->browse(
                    $validated['listing_type'] ?? null
                );

            case 'browse_study_materials':
                return $this->studyMaterialSearchTool->browse();

            case 'search_study_materials':
                $validated = Validator::make($arguments, [
                    'keyword' => ['required', 'string', 'max:100'],
                ])->validate();

                return $this->studyMaterialSearchTool->search(
                    trim($validated['keyword'])
                );

            case 'search_public_listings':
                $validated = Validator::make($arguments, [
                    'keyword' => ['required', 'string', 'max:100'],
                    'listing_type' => [
                        'nullable',
                        'in:sale,donation,wanted',
                    ],
                ])->validate();

                return $this->publicMarketplaceSearchTool->search(
                    trim($validated['keyword']),
                    $validated['listing_type'] ?? null
                );


            case 'search_mentors':
                $validated = Validator::make($arguments, [
                    'keyword' => ['required', 'string', 'max:100'],
                ])->validate();

                return $this->mentorSearchTool->searchByKeyword(
                    trim($validated['keyword'])
                );
            case 'get_marketplace_summary':
                // MarketplaceSummaryTool rejects every argument except "scope"
                // before any database query runs.
                return $this->marketplaceSummaryTool->summarize(
                    $user,
                    $arguments
                );
            case 'get_my_marketplace_listings':
                return $this->marketplacePersonalDataTool->listings($user, $arguments);

            case 'get_my_marketplace_transactions':
                return $this->marketplacePersonalDataTool->transactions($user, $arguments);

            default:
                Log::warning('Gemini requested an unknown function', [
                    'function' => $name,
                ]);

                throw new RuntimeException(
                    'The requested AI function is not allowed.'
                );
        }
    }

    /**
     * Delete a conversation belonging to the authenticated user.
     */
    public function destroyConversation(
        Request $request,
        int $conversation
    ): JsonResponse {
        $conversationData = $request->user()
            ->aiConversations()
            ->findOrFail($conversation);

        $conversationData->delete();

        return response()->json([
            'success' => true,
            'message' => 'Conversation deleted successfully.',
        ]);
    }
}
