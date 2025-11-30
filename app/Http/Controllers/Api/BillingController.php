<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Stripe\Stripe;
use Stripe\Checkout\Session as StripeSession;
use Stripe\Webhook;

class BillingController extends Controller
{
    public function __construct()
    {
        if (config('services.stripe.secret')) {
            Stripe::setApiKey(config('services.stripe.secret'));
        }
    }

    /**
     * @OA\Get(
     *     path="/api/billing/plans",
     *     tags={"Billing"},
     *     summary="List available plans",
     *     description="Get list of all active subscription plans",
     *     @OA\Response(
     *         response=200,
     *         description="Plans list",
     *         @OA\JsonContent(
     *             type="array",
     *             @OA\Items(
     *                 @OA\Property(property="id", type="integer"),
     *                 @OA\Property(property="name", type="string"),
     *                 @OA\Property(property="price", type="number"),
     *                 @OA\Property(property="files_limit", type="integer"),
     *                 @OA\Property(property="functions_limit", type="integer"),
     *             )
     *         )
     *     )
     * )
     */
    public function plans()
    {
        $plans = Plan::where('is_active', true)->get();
        return response()->json($plans);
    }

    /**
     * @OA\Post(
     *     path="/api/billing/subscribe",
     *     tags={"Billing"},
     *     summary="Subscribe to a plan",
     *     description="Create Stripe checkout session for plan subscription",
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"plan_id"},
     *             @OA\Property(property="plan_id", type="integer", example=2),
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Checkout session created",
     *         @OA\JsonContent(
     *             @OA\Property(property="checkout_url", type="string"),
     *             @OA\Property(property="session_id", type="string"),
     *         )
     *     ),
     *     @OA\Response(response=400, description="Cannot downgrade to free plan")
     * )
     */
    public function subscribe(Request $request)
    {
        $request->validate([
            'plan_id' => 'required|exists:plans,id',
        ]);

        $user = $request->user();
        $plan = Plan::findOrFail($request->plan_id);

        if ($plan->isFree()) {
            return response()->json(['message' => 'Cannot subscribe to free plan'], 400);
        }

        // Check if Stripe is configured
        if (!config('services.stripe.secret')) {
            return response()->json([
                'message' => 'Stripe is not configured. Please contact support.',
            ], 500);
        }

        try {
            // Create Stripe checkout session
            $session = StripeSession::create([
                'customer_email' => $user->email,
                'payment_method_types' => ['card'],
                'line_items' => [[
                    'price_data' => [
                        'currency' => 'usd',
                        'unit_amount' => $plan->price * 100, // Convert to cents
                        'recurring' => ['interval' => 'month'],
                        'product_data' => [
                            'name' => $plan->name,
                            'description' => $plan->description,
                        ],
                    ],
                    'quantity' => 1,
                ]],
                'mode' => 'subscription',
                'success_url' => config('app.url') . '/billing/success?session_id={CHECKOUT_SESSION_ID}',
                'cancel_url' => config('app.url') . '/billing/cancel',
                'metadata' => [
                    'user_id' => $user->id,
                    'plan_id' => $plan->id,
                ],
            ]);

            return response()->json([
                'checkout_url' => $session->url,
                'session_id' => $session->id,
            ]);

        } catch (\Exception $e) {
            Log::error('Stripe session creation failed', [
                'error' => $e->getMessage(),
                'user_id' => $user->id,
            ]);

            return response()->json([
                'message' => 'Failed to create checkout session',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function currentSubscription(Request $request)
    {
        $subscription = $request->user()->subscription;

        if (!$subscription) {
            return response()->json([
                'message' => 'No active subscription',
                'plan' => $request->user()->plan,
            ]);
        }

        return response()->json($subscription->load('plan'));
    }

    /**
     * @OA\Post(
     *     path="/api/billing/cancel",
     *     tags={"Billing"},
     *     summary="Cancel subscription",
     *     description="Cancel active subscription (effective at period end)",
     *     security={{"sanctum":{}}},
     *     @OA\Response(
     *         response=200,
     *         description="Subscription cancelled",
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string"),
     *             @OA\Property(property="subscription", type="object"),
     *         )
     *     ),
     *     @OA\Response(response=400, description="No active subscription")
     * )
     */
    public function cancel(Request $request)
    {
        $user = $request->user();
        $subscription = $user->subscription;

        if (!$subscription || !$subscription->isActive()) {
            return response()->json(['message' => 'No active subscription to cancel'], 400);
        }

        try {
            // Cancel on Stripe
            if ($subscription->stripe_subscription_id) {
                \Stripe\Subscription::update(
                    $subscription->stripe_subscription_id,
                    ['cancel_at_period_end' => true]
                );
            }

            $subscription->update([
                'status' => 'canceled',
                'ends_at' => now()->endOfMonth(),
            ]);

            return response()->json([
                'message' => 'Subscription will be canceled at the end of the billing period',
            ]);

        } catch (\Exception $e) {
            Log::error('Subscription cancellation failed', [
                'error' => $e->getMessage(),
                'user_id' => $user->id,
            ]);

            return response()->json(['message' => 'Failed to cancel subscription'], 500);
        }
    }

    /**
     * @OA\Get(
     *     path="/api/billing/usage",
     *     tags={"Billing"},
     *     summary="Get usage statistics",
     *     description="Get current plan usage (files and functions used)",
     *     security={{"sanctum":{}}},
     *     @OA\Response(
     *         response=200,
     *         description="Usage statistics",
     *         @OA\JsonContent(
     *             @OA\Property(property="plan", type="object"),
     *             @OA\Property(property="usage", type="object",
     *                 @OA\Property(property="files_used", type="integer"),
     *                 @OA\Property(property="files_limit", type="integer"),
     *                 @OA\Property(property="functions_used", type="integer"),
     *                 @OA\Property(property="functions_limit", type="integer"),
     *             ),
     *         )
     *     )
     * )
     */
    public function usage(Request $request)
    {
        $user = $request->user();

        return response()->json([
            'plan' => $user->plan,
            'usage' => [
                'files_used' => $user->files_used_this_month,
                'files_limit' => $user->plan->files_limit,
                'functions_used' => $user->functions_used_this_month,
                'functions_limit' => $user->plan->functions_limit,
                'reset_at' => $user->usage_reset_at,
            ],
            'recent_jobs' => $user->testGenerationJobs()
                ->latest()
                ->limit(10)
                ->get(),
        ]);
    }

    public function webhook(Request $request)
    {
        $webhookSecret = config('services.stripe.webhook_secret');

        if (!$webhookSecret) {
            Log::error('Stripe webhook secret not configured');
            return response('Webhook secret not configured', 500);
        }

        try {
            $payload = $request->getContent();
            $sigHeader = $request->header('Stripe-Signature');

            $event = Webhook::constructEvent(
                $payload,
                $sigHeader,
                $webhookSecret
            );

            // Handle different event types
            switch ($event->type) {
                case 'checkout.session.completed':
                    $this->handleCheckoutCompleted($event->data->object);
                    break;

                case 'customer.subscription.updated':
                    $this->handleSubscriptionUpdated($event->data->object);
                    break;

                case 'customer.subscription.deleted':
                    $this->handleSubscriptionDeleted($event->data->object);
                    break;

                case 'invoice.payment_failed':
                    $this->handlePaymentFailed($event->data->object);
                    break;
            }

            return response('', 200);

        } catch (\Exception $e) {
            Log::error('Stripe webhook error', [
                'error' => $e->getMessage(),
            ]);

            return response('Webhook error', 400);
        }
    }

    protected function handleCheckoutCompleted($session)
    {
        $userId = $session->metadata->user_id;
        $planId = $session->metadata->plan_id;

        $user = \App\Models\User::find($userId);
        $plan = Plan::find($planId);

        if ($user && $plan) {
            Subscription::create([
                'user_id' => $user->id,
                'plan_id' => $plan->id,
                'stripe_subscription_id' => $session->subscription,
                'stripe_customer_id' => $session->customer,
                'status' => 'active',
            ]);

            $user->update(['plan_id' => $plan->id]);

            Log::info('Subscription created', ['user_id' => $userId]);
        }
    }

    protected function handleSubscriptionUpdated($subscription)
    {
        $dbSubscription = Subscription::where('stripe_subscription_id', $subscription->id)->first();

        if ($dbSubscription) {
            $dbSubscription->update([
                'status' => $subscription->status,
            ]);
        }
    }

    protected function handleSubscriptionDeleted($subscription)
    {
        $dbSubscription = Subscription::where('stripe_subscription_id', $subscription->id)->first();

        if ($dbSubscription) {
            $freePlan = Plan::where('slug', 'free')->first();
            
            $dbSubscription->update(['status' => 'canceled']);
            $dbSubscription->user->update(['plan_id' => $freePlan?->id]);
        }
    }

    protected function handlePaymentFailed($invoice)
    {
        Log::warning('Payment failed', [
            'invoice_id' => $invoice->id,
            'customer' => $invoice->customer,
        ]);
    }
}
