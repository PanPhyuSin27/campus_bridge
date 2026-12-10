<?php

namespace App\Http\Controllers\Api\V1\AI;

use App\Http\Controllers\Controller;
use App\Services\AI\AISystemPrompt;
use App\Services\AI\GeminiService;
use App\Services\AI\Tools\MentorSearchTool;
use App\Services\AI\Tools\MarketplaceAssistantTool;
use App\Services\AI\Tools\PublicMarketplaceSearchTool;
use App\Models\User;
use App\Services\AI\Tools\StudyMaterialSearchTool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use App\Services\AI\Tools\MarketplacePurchaseRequestTool;
use RuntimeException;

class AIChatController extends Controller
{
    public function __construct(
        private readonly GeminiService $geminiService,
        private readonly AISystemPrompt $systemPrompt,
        private readonly MentorSearchTool $mentorSearchTool,
        private readonly MarketplaceAssistantTool $marketplaceAssistantTool,
        private readonly PublicMarketplaceSearchTool $publicMarketplaceSearchTool,
        private readonly StudyMaterialSearchTool $studyMaterialSearchTool,
        private readonly MarketplacePurchaseRequestTool $marketplacePurchaseRequestTool,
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
            . "- Seller overview results belong only to the authenticated user.\n"
            . "- Public listing search only returns listings visible through the public search tool.\n"
            . "- Never reveal private meeting URLs or confidential information.\n"
            . "- For general programming and learning questions, explain step by step.";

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
        return [

            [
                'name' => 'browse_marketplace',
                'description' => 'Browse publicly visible Campus_Bridge Marketplace listings. Use this for general Marketplace browsing and public listing counts. Use listing_type to filter by sale, donation, or wanted when the user asks about a specific listing type. Do NOT use get_seller_overview for general public Marketplace questions.',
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
                'name' => 'get_seller_overview',
                'description' => 'Get marketplace listing and request statistics belonging only to the currently authenticated user.',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'keyword' => [
                            'type' => 'STRING',
                            'description' => 'Optional listing title or keyword.',
                        ],
                        'listing_type' => [
                            'type' => 'STRING',
                            'enum' => ['sale', 'donation', 'wanted'],
                            'description' => 'Optional listing type filter.',
                        ],
                        'status' => [
                            'type' => 'STRING',
                            'enum' => ['pending', 'active', 'reserved', 'sold', 'closed'],
                            'description' => 'Optional listing status filter.',
                        ],
                    ],
                ],
            ],
            [
                'name' => 'get_my_purchase_requests',
                'description' => 'Get purchase requests submitted BY the currently authenticated user to other sellers. Use this when the user asks how many Marketplace requests they have sent, their own purchase request history, or details of items they requested from sellers. This is BUYER-SIDE data only. Do NOT use get_seller_overview for this purpose. get_seller_overview is only for requests received on the user own listings.',
                'parameters' => [
                    'type' => 'OBJECT',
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
            case 'get_my_purchase_requests':

                // Always use the authenticated user.
                // Never accept a buyer_id from Gemini.
                return $this->marketplacePurchaseRequestTool
                    ->getMyPurchaseRequests($user);

            case 'get_seller_overview':
                $validated = Validator::make($arguments, [
                    'keyword' => ['nullable', 'string', 'max:100'],
                    'listing_type' => [
                        'nullable',
                        'in:sale,donation,wanted',
                    ],
                    'status' => [
                        'nullable',
                        'in:pending,active,reserved,sold,closed',
                    ],
                ])->validate();

                // IMPORTANT:
                // Always use the authenticated user.
                // Never accept a user_id from Gemini.
                return $this->marketplaceAssistantTool->getSellerOverview(
                    $user,
                    isset($validated['keyword'])
                        ? trim($validated['keyword'])
                        : null,
                    $validated['listing_type'] ?? null,
                    $validated['status'] ?? null
                );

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
