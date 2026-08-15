<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class AiController extends Controller
{
    /**
     * Gemini models.
     *
     * Primary model first.
     */
    private array $models = [
        'gemini-3.5-flash',
        'gemini-3.1-flash-lite',
        'gemini-flash-lite-latest',
    ];

    /**
     * Chat with AI.
     */
    public function chat(Request $request)
    {
        $validated = $request->validate([
            'message' => 'required|string|max:2000',
            'history' => 'nullable|array|max:20',
            'history.*.role' => 'required|string|in:user,model',
            'history.*.text' => 'required|string|max:5000',
        ]);

        try {
            $message = trim($validated['message']);

            /*
            |--------------------------------------------------------------------------
            | 1. Find relevant products
            |--------------------------------------------------------------------------
            */

            $products = $this->findProducts($message);

            /*
            |--------------------------------------------------------------------------
            | 2. Build product context
            |--------------------------------------------------------------------------
            */

            $productContext = $this->buildProductContext($products);

            /*
            |--------------------------------------------------------------------------
            | 3. System instructions
            |--------------------------------------------------------------------------
            */

            $systemPrompt = <<<PROMPT
You are the AI shopping and customer support assistant for an IPS, solar panel,
inverter, battery, electronics and energy products business.

Your job is to behave like a helpful, natural, conversational AI assistant.

IMPORTANT RULES:

1. When product information is provided from the database, the database is the
   source of truth.

2. NEVER invent:
   - product prices
   - discount prices
   - stock quantities
   - SKU
   - brand
   - category
   - specifications
   - warranty
   - product availability

3. If the customer asks for a product price and the database contains the price,
   clearly give the price.

4. If both regular price and discount price exist, clearly explain both.

5. If discount_price is lower than price, explain that the customer can currently
   buy it at the discount price.

6. If the customer asks about stock, use the database stock value.

7. If stock is 0, clearly say the product is currently out of stock.

8. If the requested product is not found in the database context, say that you
   could not find that product in the current product database instead of
   inventing information.

9. Understand natural language, Bengali, Banglish and English.

10. For example:
    "rahim afrooz 1 er price koto?"
    means the customer wants the price of Rahim Afrooz 1.

11. Do not unnecessarily repeat the entire product information when the customer
    asks a simple follow-up question.

12. Remember the conversation history provided by the application.

13. If the user asks a general question unrelated to products, answer normally
    when possible.

14. If the customer asks whether they should buy a product, use the available
    product information and explain the reasoning.

15. Keep answers concise and useful unless the customer asks for detailed
    information.

CURRENT PRODUCT DATABASE CONTEXT:

$productContext
PROMPT;

            /*
            |--------------------------------------------------------------------------
            | 4. Build Gemini conversation
            |--------------------------------------------------------------------------
            */

            $contents = [];

            if (!empty($validated['history'])) {
                foreach ($validated['history'] as $item) {
                    $contents[] = [
                        'role' => $item['role'],
                        'parts' => [
                            [
                                'text' => $item['text'],
                            ],
                        ],
                    ];
                }
            }

            /*
            |--------------------------------------------------------------------------
            | Current user message
            |--------------------------------------------------------------------------
            */

            $contents[] = [
                'role' => 'user',
                'parts' => [
                    [
                        'text' => $systemPrompt . "\n\nCUSTOMER MESSAGE:\n" . $message,
                    ],
                ],
            ];

            /*
            |--------------------------------------------------------------------------
            | 5. API key
            |--------------------------------------------------------------------------
            */

            $apiKey = env('GEMINI_API_KEY');

            if (!$apiKey) {
                return response()->json([
                    'success' => false,
                    'message' => 'Gemini API key is not configured.',
                ], 500);
            }

            /*
            |--------------------------------------------------------------------------
            | 6. Call Gemini
            |--------------------------------------------------------------------------
            */

            [$data, $lastError] = $this->callGemini(
                apiKey: $apiKey,
                contents: $contents
            );

            /*
            |--------------------------------------------------------------------------
            | 7. Handle Gemini failure
            |--------------------------------------------------------------------------
            */

            if (!$data) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unable to connect with AI service.',
                    'error' => config('app.debug') ? $lastError : null,
                ], 503);
            }

            /*
            |--------------------------------------------------------------------------
            | 8. Extract answer
            |--------------------------------------------------------------------------
            */

            $answer = $this->extractGeminiText($data);

            if (!$answer) {
                return response()->json([
                    'success' => false,
                    'message' => 'AI returned an empty response.',
                ], 500);
            }

            /*
            |--------------------------------------------------------------------------
            | 9. Return response
            |--------------------------------------------------------------------------
            */

            return response()->json([
                'success' => true,
                'message' => trim($answer),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Unable to process AI request.',
                'error' => config('app.debug')
                    ? $e->getMessage()
                    : null,
            ], 500);
        }
    }

    /**
     * Find relevant products.
     */
    private function findProducts(string $message)
    {
        /*
        |--------------------------------------------------------------------------
        | First: exact-ish search
        |--------------------------------------------------------------------------
        */

        $products = Product::with([
            'category',
            'brand',
            'inventory',
        ])
            ->where('status', 1)
            ->where(function ($query) use ($message) {
                $query
                    ->where('name', 'like', '%' . $message . '%')
                    ->orWhere('sku', 'like', '%' . $message . '%')
                    ->orWhere('short_description', 'like', '%' . $message . '%')
                    ->orWhere('description', 'like', '%' . $message . '%');
            })
            ->limit(10)
            ->get();

        if ($products->isNotEmpty()) {
            return $products;
        }

        /*
        |--------------------------------------------------------------------------
        | Second: word based search
        |--------------------------------------------------------------------------
        */

        $words = preg_split('/\s+/', trim($message));

        $words = array_filter($words, function ($word) {
            return mb_strlen($word) >= 3;
        });

        if (empty($words)) {
            return collect();
        }

        return Product::with([
            'category',
            'brand',
            'inventory',
        ])
            ->where('status', 1)
            ->where(function ($query) use ($words) {
                foreach ($words as $word) {
                    $word = trim($word);

                    $query
                        ->orWhere('name', 'like', '%' . $word . '%')
                        ->orWhere('sku', 'like', '%' . $word . '%')
                        ->orWhere('short_description', 'like', '%' . $word . '%')
                        ->orWhere('description', 'like', '%' . $word . '%');
                }
            })
            ->limit(10)
            ->get();
    }

    /**
     * Build product context for Gemini.
     */
    private function buildProductContext($products): string
    {
        if ($products->isEmpty()) {
            return 'No matching product was found in the current product database.';
        }

        $context = '';

        foreach ($products as $product) {
            $context .= "\n---------------- PRODUCT ----------------\n";

            $context .= 'ID: ' . ($product->id ?? 'N/A') . "\n";
            $context .= 'Name: ' . ($product->name ?? 'N/A') . "\n";
            $context .= 'SKU: ' . ($product->sku ?? 'N/A') . "\n";

            $context .= 'Regular Price: '
                . ($product->price !== null
                    ? number_format((float) $product->price, 2)
                    : 'N/A')
                . "\n";

            $context .= 'Discount Price: '
                . ($product->discount_price !== null
                    ? number_format((float) $product->discount_price, 2)
                    : 'N/A')
                . "\n";

            $context .= 'Stock: ' . ($product->stock ?? 'N/A') . "\n";

            $context .= 'Category: '
                . ($product->category?->name ?? 'N/A')
                . "\n";

            $context .= 'Brand: '
                . ($product->brand?->name ?? 'N/A')
                . "\n";

            $context .= 'Short Description: '
                . ($product->short_description ?? 'N/A')
                . "\n";

            $context .= 'Description: '
                . ($product->description ?? 'N/A')
                . "\n";

            $context .= 'Specification: '
                . ($product->specification ?? 'N/A')
                . "\n";

            $context .= 'Warranty: '
                . ($product->warranty ?? 'N/A')
                . "\n";

            /*
            |--------------------------------------------------------------------------
            | Inventory relation
            |--------------------------------------------------------------------------
            */

            if ($product->inventory) {
                $context .= 'Inventory Data: '
                    . json_encode(
                        $product->inventory->toArray(),
                        JSON_UNESCAPED_UNICODE
                    )
                    . "\n";
            }
        }

        return $context;
    }

    /**
     * Call Gemini API with retry and fallback models.
     */
    private function callGemini(
        string $apiKey,
        array $contents
    ): array {
        $lastError = null;

        foreach ($this->models as $model) {
            for ($attempt = 1; $attempt <= 3; $attempt++) {
                try {
                    $response = Http::timeout(60)
                        ->withHeaders([
                            'Content-Type' => 'application/json',
                            'x-goog-api-key' => $apiKey,
                        ])
                        ->post(
                            'https://generativelanguage.googleapis.com/v1beta/models/'
                            . $model
                            . ':generateContent',
                            [
                                'contents' => $contents,

                                'generationConfig' => [
                                    'temperature' => 0.4,
                                    'maxOutputTokens' => 2048,
                                ],
                            ]
                        );

                    if ($response->successful()) {
                        return [
                            $response->json(),
                            null,
                        ];
                    }

                    $lastError = $response->body();

                    /*
                    |--------------------------------------------------------------------------
                    | Retry temporary errors
                    |--------------------------------------------------------------------------
                    */

                    if (!in_array(
                        $response->status(),
                        [429, 500, 502, 503, 504],
                        true
                    )) {
                        break;
                    }

                    if ($attempt < 3) {
                        sleep($attempt * 2);
                    }
                } catch (\Throwable $e) {
                    $lastError = $e->getMessage();

                    if ($attempt < 3) {
                        sleep($attempt * 2);
                    }
                }
            }
        }

        return [
            null,
            $lastError,
        ];
    }

    /**
     * Extract text from Gemini response.
     */
    private function extractGeminiText(array $data): ?string
    {
        return $data['candidates'][0]['content']['parts'][0]['text']
            ?? null;
    }

    /**
     * AI product/system recommendation.
     */
    public function recommendation(Request $request)
    {
        $validated = $request->validate([
            'appliances' => 'required|array|min:1',

            'appliances.*.name' => 'required|string|max:255',

            'appliances.*.watts' => 'required|numeric|min:0',

            'appliances.*.quantity' => 'required|integer|min:1',

            'appliances.*.hours' => 'required|numeric|min:0|max:24',
        ]);

        try {
            /*
            |--------------------------------------------------------------------------
            | Calculate load
            |--------------------------------------------------------------------------
            */

            $totalWatts = 0;
            $dailyWh = 0;

            foreach ($validated['appliances'] as $appliance) {
                $load =
                    $appliance['watts']
                    * $appliance['quantity'];

                $totalWatts += $load;

                $dailyWh +=
                    $load
                    * $appliance['hours'];
            }

            /*
            |--------------------------------------------------------------------------
            | Recommendation prompt
            |--------------------------------------------------------------------------
            */

            $applianceJson = json_encode(
                $validated['appliances'],
                JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
            );

            $prompt = <<<PROMPT
You are an expert IPS, solar panel, inverter and battery recommendation assistant.

The customer provided the following appliance information:

$applianceJson

Calculated total running load:
{$totalWatts} watts.

Calculated estimated daily energy consumption:
{$dailyWh} Wh.

Provide a practical recommendation containing:

1. Total load
2. Estimated daily energy consumption
3. Recommended inverter capacity
4. Recommended IPS capacity if applicable
5. Recommended battery capacity
6. Recommended solar panel total wattage
7. Approximate number of solar panels
8. Important assumptions
9. Short explanation for the customer

Consider:

- inverter efficiency
- battery efficiency
- surge load
- backup requirements
- reasonable solar generation assumptions

Do not present this as an exact engineering design.

Clearly explain that final sizing can vary depending on:

- appliance starting surge
- battery type
- desired backup time
- sunlight availability
- inverter efficiency
- actual usage

Use simple language that a normal customer can understand.
PROMPT;

            /*
            |--------------------------------------------------------------------------
            | API key
            |--------------------------------------------------------------------------
            */

            $apiKey = env('GEMINI_API_KEY');

            if (!$apiKey) {
                return response()->json([
                    'success' => false,
                    'message' => 'Gemini API key is not configured.',
                ], 500);
            }

            /*
            |--------------------------------------------------------------------------
            | Call Gemini
            |--------------------------------------------------------------------------
            */

            [$data, $lastError] = $this->callGemini(
                apiKey: $apiKey,
                contents: [
                    [
                        'role' => 'user',
                        'parts' => [
                            [
                                'text' => $prompt,
                            ],
                        ],
                    ],
                ]
            );

            if (!$data) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unable to generate AI recommendation.',
                    'error' => config('app.debug')
                        ? $lastError
                        : null,
                ], 503);
            }

            /*
            |--------------------------------------------------------------------------
            | Extract recommendation
            |--------------------------------------------------------------------------
            */

            $recommendation = $this->extractGeminiText($data);

            if (!$recommendation) {
                return response()->json([
                    'success' => false,
                    'message' => 'AI returned an empty recommendation.',
                ], 500);
            }

            return response()->json([
                'success' => true,

                'calculation' => [
                    'total_watts' => $totalWatts,
                    'daily_wh' => $dailyWh,
                ],

                'recommendation' => trim($recommendation),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Unable to generate AI recommendation.',
                'error' => config('app.debug')
                    ? $e->getMessage()
                    : null,
            ], 500);
        }
    }
}