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
use App\Services\AI\Tools\MarketplaceOwnPostIncomingRequestsTool;
use App\Services\AI\Tools\MarketplaceOwnPostIncomingOffersTool;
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
        private readonly MarketplaceOwnPostIncomingRequestsTool $marketplaceOwnPostIncomingRequestsTool,
        private readonly MarketplaceOwnPostIncomingOffersTool $marketplaceOwnPostIncomingOffersTool,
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

        $latestMessage = $validated['message'];
        $smallTalkResponse = $this->smallTalkResponse($latestMessage);
        $relevantHistory = $this->shouldKeepConversationHistory($latestMessage, $history)
            ? $history
            : [];

        $messages = array_merge($relevantHistory, [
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
            . "- Use get_my_post_incoming_requests with the full title when asked who requested or how many requests a particular one of the signed-in user's posts has. It returns the total and requester names/statuses for that owned post only.\n"
            . "- Explain the listing type as Needed; its unchanged backend/API listing_type value is wanted. Use Needed in answers and preserve exact current UI labels for navigation.\n"
            . "- Use get_my_post_incoming_offers when asked who sent offers to or how many offers the signed-in user's own Needed posts received. For a specific post, include its full title; for general questions, omit post_title. For exact accepted incoming offers, set status to accepted and omit post_title unless the user names one; this returns raw accepted only and excludes completed.\n"
            . "- Interpret 'my accepted post/offers' in an incoming-offer sender/count question as accepted incoming offers on the user's own Needed posts. Do not ask for a title unless the user identifies one specific post.\n"
            . "- Needed posts receive offers; Sale and Donation posts send offers to Needed posts. Do not direct users to the UI when the authorized incoming-offer tool can answer.\n"
            . "- Use exact full titles for title-based filters. In incoming_requests and received_offers, filter on the user's own target listing. In request_history, filter on the requested target. In sent_offers, filter on the user's own source listing. Omit post_title from get_my_post_incoming_offers for general questions.\n"
            . "- If a title is ambiguous, ask for a distinguishing listing type or direct the user to the history page to select the post. Never guess. If truncated is true, tell the user there are additional matches.\n"
            . "- Never ask for or accept listing IDs, request IDs, offer IDs, transaction IDs, or user IDs.\n"
            . "- The request_history scope maps to Sent Requests (outgoing Browse and Matched Requests). The incoming_requests scope maps to My Posts > Incoming Requests (requests received on the user's listings).\n"
            . "- The sent_offers scope maps to My Posts > Offers > Sent (the Sale/Donation owner offering). The received_offers scope maps to My Posts > Offers > Received (the Needed owner receiving an offer).\n"
            . "- Never count sent offers as outgoing requests. Never mix requests and offers in one count.\n"
            . "- Distinguish raw statuses from UI history filters: get_my_post_incoming_offers status=accepted is exact and excludes completed; get_my_marketplace_transactions status=accepted includes completed, which still displays as Completed. Marketplace summary raw_status_counts.accepted is exact; ui_filter_counts.accepted includes completed.\n"
            . "- For 'How many accepted offers do I have?', use the dedicated incoming-offers tool with status=accepted and state this is the exact accepted incoming-offer count. If the user means the Accepted history filter across posts, use received_offers ui_filter_counts.accepted. For one post's UI-filter rows, use get_my_marketplace_transactions with received_offers, its exact title and status=accepted; count only if not truncated because no total_count is returned. Clarify sent versus received only when context does not establish direction.\n"
            . "- Generic personal listing/history tools return up to 20 rows. Dedicated post incoming-request and incoming-offer tools return up to 100 rows each. Summary tools return aggregate counts, not rows.\n"
            . "- Never reveal private meeting URLs or confidential information.\n"
            . "- For general programming and learning questions, explain step by step.\n"
            . "- Treat greetings and questions about your capabilities as standalone requests; answer them directly without repeating previous tool results.\n"
            . "- Use prior messages only when the latest request clearly follows up on them or concerns the same topic.\n"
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
            $assistantContent = $smallTalkResponse ?? $this->geminiService->chatWithTools(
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
     * Answer greetings and capability questions locally so stale conversation
     * content cannot be mistaken for the current request and no tools are run.
     */
    private function smallTalkResponse(string $message): ?string
    {
        $normalized = mb_strtolower(trim($message));

        if (preg_match('/^(?:hi|hello|hey|hiya|greetings|good\s+(?:morning|afternoon|evening))(?:\s+there)?[!.?,\s]*$/iu', $normalized)
            || preg_match('/^(?:မင်္ဂလာပါ|ဟယ်လို|ဟလို|နေကောင်းလား)[!?.၊,\s]*$/u', $normalized)) {
            return preg_match('/[\x{1000}-\x{109F}]/u', $normalized)
                ? 'မင်္ဂလာပါ! CampusBridge မှာ ဘာကူညီပေးရမလဲ?'
                : 'Hello! How can I help you with CampusBridge today?';
        }

        if (preg_match('/\b(?:what\s+can\s+you\s+do|what\s+are\s+you\s+able\s+to\s+do|what\s+can\s+you\s+help\s+me\s+with|what\s+do\s+you\s+help\s+with|your\s+capabilities)\b/i', $normalized)
            || preg_match('/(?:ဘာတွေကူညီပေးနိုင်|ဘာကူညီပေးနိုင်|ဘာလုပ်ပေးနိုင်|ဘာလုပ်နိုင်)/u', $normalized)) {
            return preg_match('/[\x{1000}-\x{109F}]/u', $normalized)
                ? 'ကျွန်ုပ်က CampusBridge အသုံးပြုနည်း၊ Marketplace ပို့စ်များနှင့် သင့်ကိုယ်ပိုင် requests/offers၊ mentor များ၊ study materials များအကြောင်း ကူညီနိုင်ပါတယ်။ ပညာရေးနဲ့ programming မေးခွန်းတွေကိုလည်း ရှင်းပြပေးနိုင်ပါတယ်။'
                : 'I can explain CampusBridge features, search public Marketplace posts, look up authorized information about your own posts and their requests or offers, find mentors and study materials, and help with academic or programming questions. I can’t create or change transactions or access private booking records.';
        }

        return null;
    }

    /**
     * Keep prior turns for explicit follow-ups or when the latest question
     * shares meaningful terms with the immediately preceding exchange.
     * Self-contained unrelated questions start with only their own message.
     *
     * @param array<int, array{role:string, content:string}> $history
     */
    private function shouldKeepConversationHistory(string $message, array $history): bool
    {
        if ($history === []) {
            return false;
        }

        $normalized = mb_strtolower(trim($message));
        if (preg_match('/\b(show\s+me\s+more|tell\s+me\s+more|more\s+about|what\s+about|explain\s+(?:that|this|it)|why\s+(?:is|are|does|do|did|was|were|that|this|it)|the\s+(?:first|second|third|last|next)\s+one|those|these|them|they|it|that|this)\b/i', $normalized)
            || preg_match('/(?:အဲဒါ|ဒါ|နောက်ထပ်|ပိုပြီး|ဒုတိယ|ပထမ)/u', $normalized)
            || $this->isImplicitScenarioFollowUp($normalized)) {
            return true;
        }

        $previousExchange = array_slice($history, -2);
        $currentTerms = $this->meaningfulTerms($message);
        $previousTerms = $this->meaningfulTerms(implode(' ', array_column($previousExchange, 'content')));

        return array_intersect($currentTerms, $previousTerms) !== [];
    }

    private function isImplicitScenarioFollowUp(string $message): bool
    {
        return preg_match('/^(?:what\s+happens\s+if|what\s+if)\s+(?:nobody|no\s+one|both|all|only\s+one|two|three|another|multiple)\b.*\b(?:accept|accepts|accepted|approve|approves|confirm|confirms|respond|responds)\b/i', $message) === 1
            || preg_match('/^(?:can|could|would|will|do|does)\s+(?:they|learners|mentors)\b.*\b(?:change|move|reschedule|cancel|accept|decline|respond)\b/i', $message) === 1;
    }

    /** @return list<string> */
    private function meaningfulTerms(string $text): array
    {
        preg_match_all('/[\p{L}\p{N}]{3,}/u', mb_strtolower($text), $matches);
        $stopWords = [
            'the', 'and', 'for', 'with', 'from', 'that', 'this', 'what', 'when',
            'where', 'which', 'who', 'how', 'can', 'could', 'would', 'should',
            'please', 'show', 'tell', 'about', 'have', 'has', 'did', 'does',
            'your', 'you', 'are', 'was', 'were', 'then', 'also', 'more',
        ];

        return array_values(array_diff(array_unique($matches[0] ?? []), $stopWords));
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
                'description' => 'Browse publicly visible Campus_Bridge Marketplace listings. Use this for general Marketplace browsing and public listing counts. Filter by Sale, Donation, or Needed; the backend/API filter value for Needed remains wanted.',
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
                'description' => 'Search publicly visible Campus_Bridge Marketplace listings by keyword and optional listing type. The backend/API listing_type value wanted means Needed.',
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
                'description' => 'Retrieve the signed-in user’s own Marketplace listing titles, types and listing statuses. All filters are optional. Explain backend/API listing_type wanted as Needed.',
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
            [
                'name' => 'get_my_post_incoming_requests',
                'description' => 'Return the total incoming request count and requester display names/statuses for exactly one post owned by the signed-in user. Resolve by full post title, optionally narrowed by listing type; if duplicate owned posts still match, ask the user to clarify. Does not accept IDs.',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'post_title' => [
                            'type' => 'STRING',
                            'description' => 'Full current title of one of the signed-in user’s own Marketplace posts.',
                        ],
                        'listing_type' => $listingType,
                    ],
                    'required' => ['post_title'],
                ],
            ],
            [
                'name' => 'get_my_post_incoming_offers',
                'description' => 'Return incoming matched offers for the signed-in student’s own Needed posts (backend/API listing_type wanted). Omit post_title to search all owned Needed posts; use the full title for one post. Optionally filter by exact raw offer status (for example accepted, which excludes completed) and listing type. Returns total count and only post title, sender display name and offer status. Does not accept IDs.',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'post_title' => [
                            'type' => 'STRING',
                            'description' => 'Optional full current title of one of the signed-in student’s own Needed posts. Omit to search all owned Needed posts.',
                        ],
                        'listing_type' => $listingType,
                        'status' => [
                            'type' => 'STRING',
                            'enum' => ['pending', 'accepted', 'rejected', 'cancelled', 'completed'],
                            'description' => 'Optional exact offer status filter. Accepted filters only accepted offers.',
                        ],
                    ],
                    'required' => [],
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
        $validation = $this->validateToolArguments($name, $arguments);
        if (! $validation['valid']) {
            return $validation['error'];
        }

        $arguments = $validation['arguments'];

        switch ($name) {

            case 'browse_marketplace':
                return $this->publicMarketplaceSearchTool->browse(
                    $arguments['listing_type'] ?? null
                );

            case 'browse_study_materials':
                return $this->studyMaterialSearchTool->browse();

            case 'search_study_materials':
                return $this->studyMaterialSearchTool->search(
                    trim($arguments['keyword'])
                );

            case 'search_public_listings':
                return $this->publicMarketplaceSearchTool->search(
                    trim($arguments['keyword']),
                    $arguments['listing_type'] ?? null
                );


            case 'search_mentors':
                return $this->mentorSearchTool->searchByKeyword(
                    trim($arguments['keyword'])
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

            case 'get_my_post_incoming_requests':
                return $this->marketplaceOwnPostIncomingRequestsTool->lookup($user, $arguments);

            case 'get_my_post_incoming_offers':
                return $this->marketplaceOwnPostIncomingOffersTool->lookup($user, $arguments);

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
     * Validate every tool call before dispatch so unexpected keys can never
     * be silently discarded by Laravel's Validator.
     *
     * @return array{valid: true, arguments: array<string, mixed>}|array{valid: false, error: array{status: string, error: string, message: string}}
     */
    private function validateToolArguments(string $name, array $arguments): array
    {
        $listingTypes = implode(',', MarketplacePersonalDataTool::LISTING_TYPES);
        $listingStatuses = implode(',', MarketplacePersonalDataTool::LISTING_STATUSES);
        $transactionScopes = implode(',', MarketplacePersonalDataTool::TRANSACTION_SCOPES);
        $historyStatuses = implode(',', MarketplaceHistoryStatusFilter::UI_STATUSES);

        $rules = match ($name) {
            'browse_marketplace' => [
                'listing_type' => ['sometimes', 'nullable', 'string', "in:{$listingTypes}"],
            ],
            'browse_study_materials' => [],
            'search_study_materials', 'search_public_listings', 'search_mentors' => [
                'keyword' => ['required', 'string', 'max:100', 'regex:/\\S/'],
                ...($name === 'search_public_listings' ? [
                    'listing_type' => ['sometimes', 'nullable', 'string', "in:{$listingTypes}"],
                ] : []),
            ],
            'get_marketplace_summary' => [
                'scope' => ['required', 'string', 'in:my_listings,request_history,incoming_requests,sent_offers,received_offers'],
            ],
            'get_my_marketplace_listings' => [
                'listing_title' => ['sometimes', 'required', 'string', 'max:180'],
                'listing_type' => ['sometimes', 'required', 'string', "in:{$listingTypes}"],
                'status' => ['sometimes', 'required', 'string', "in:{$listingStatuses}"],
            ],
            'get_my_marketplace_transactions' => [
                'scope' => ['required', 'string', "in:{$transactionScopes}"],
                'listing_title' => ['sometimes', 'required', 'string', 'max:180'],
                'listing_type' => ['sometimes', 'required', 'string', "in:{$listingTypes}"],
                'status' => ['sometimes', 'required', 'string', "in:{$historyStatuses}"],
            ],
            'get_my_post_incoming_requests' => [
                'post_title' => ['required', 'string', 'max:180'],
                'listing_type' => ['sometimes', 'required', 'string', "in:{$listingTypes}"],
            ],
            'get_my_post_incoming_offers' => [
                'post_title' => ['sometimes', 'required', 'string', 'max:180'],
                'listing_type' => ['sometimes', 'required', 'string', "in:{$listingTypes}"],
                'status' => ['sometimes', 'required', 'string', 'in:pending,accepted,rejected,cancelled,completed'],
            ],
            default => [],
        };

        foreach (array_keys($arguments) as $key) {
            if (! is_string($key) || ! array_key_exists($key, $rules)) {
                return [
                    'valid' => false,
                    'error' => [
                        'status' => 'error',
                        'error' => 'unexpected_arguments',
                        'message' => 'The tool received unsupported arguments. Use only its declared arguments.',
                    ],
                ];
            }
        }

        $validator = Validator::make($arguments, $rules);
        if ($validator->fails()) {
            return [
                'valid' => false,
                'error' => [
                    'status' => 'error',
                    'error' => 'invalid_arguments',
                    'message' => 'The tool arguments are invalid or incomplete.',
                ],
            ];
        }

        return [
            'valid' => true,
            'arguments' => $validator->validated(),
        ];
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
