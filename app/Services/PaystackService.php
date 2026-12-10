<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PaystackService
{
    private $secretKey;
    private $baseUrl;

    public function __construct()
    {
        $this->secretKey = config('services.paystack.secret_key');
        $this->baseUrl = 'https://api.paystack.co';
    }

    /**
     * Create transfer recipient for vendor payments
     */
    public function createTransferRecipient($data)
    {
        try {
            // Validate account number format before sending to Paystack
            if (isset($data['account_number'])) {
                if (!preg_match('/^\d{10,11}$/', $data['account_number'])) {
                    return [
                        'success' => false,
                        'message' => 'Invalid account number format. Must be 10-11 digits only.',
                        'error' => 'ACCOUNT_NUMBER_FORMAT_ERROR'
                    ];
                }
            }

            // Validate bank code format
            if (isset($data['bank_code'])) {
                if (!preg_match('/^\d{3,10}$/', $data['bank_code'])) {
                    return [
                        'success' => false,
                        'message' => 'Invalid bank code format. Must be 3-10 digits only.',
                        'error' => 'BANK_CODE_FORMAT_ERROR'
                    ];
                }
            }
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $this->secretKey,
                'Content-Type' => 'application/json',
            ])->post($this->baseUrl . '/transferrecipient', $data);

            $responseData = $response->json();

            if ($response->successful() && $responseData['status']) {
                return [
                    'success' => true,
                    'data' => $responseData['data'],
                    'message' => $responseData['message'] ?? 'Transfer recipient created successfully'
                ];
            }

            return [
                'success' => false,
                'message' => $responseData['message'] ?? 'Failed to create transfer recipient',
                'error' => $responseData
            ];

        } catch (\Exception $e) {
            Log::error('Paystack createTransferRecipient failed', [
                'data' => $data,
                'error' => $e->getMessage(),
                'error_class' => get_class($e),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ]);

            return [
                'success' => false,
                'message' => 'Transfer recipient creation failed: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Initiate transfer to recipient
     */
    public function initiateTransfer($data)
    {
        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $this->secretKey,
                'Content-Type' => 'application/json',
            ])->post($this->baseUrl . '/transfer', $data);

            $responseData = $response->json();

            if ($response->successful() && $responseData['status']) {
                return [
                    'success' => true,
                    'data' => $responseData['data'],
                    'message' => $responseData['message'] ?? 'Transfer initiated successfully'
                ];
            }

            return [
                'success' => false,
                'message' => $responseData['message'] ?? 'Transfer initiation failed',
                'error' => $responseData
            ];

        } catch (\Exception $e) {
            Log::error('Paystack initiateTransfer failed', [
                'data' => $data,
                'error' => $e->getMessage(),
                'error_class' => get_class($e),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ]);

            return [
                'success' => false,
                'message' => 'Transfer initiation failed: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Verify transfer status by transfer code
     */
    public function verifyTransfer($transferCode)
    {
        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $this->secretKey,
            ])->get($this->baseUrl . '/transfer/' . $transferCode);

            $responseData = $response->json();

            if ($response->successful() && $responseData['status']) {
                return [
                    'success' => true,
                    'data' => $responseData['data'],
                    'message' => $responseData['message'] ?? 'Transfer verification successful'
                ];
            }

            return [
                'success' => false,
                'message' => $responseData['message'] ?? 'Transfer verification failed'
            ];

        } catch (\Exception $e) {
            Log::error('Paystack verifyTransfer failed', [
                'transfer_code' => $transferCode,
                'error' => $e->getMessage()
            ]);

            return [
                'success' => false,
                'message' => 'Transfer verification failed: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Create a Paystack customer, needed before a dedicated virtual account can be assigned
     */
    public function createCustomer($data)
    {
        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $this->secretKey,
                'Content-Type' => 'application/json',
            ])->post($this->baseUrl . '/customer', $data);

            $responseData = $response->json();

            if ($response->successful() && $responseData['status']) {
                return [
                    'success' => true,
                    'data' => $responseData['data'],
                    'message' => $responseData['message'] ?? 'Customer created successfully'
                ];
            }

            return [
                'success' => false,
                'message' => $responseData['message'] ?? 'Failed to create customer',
                'error' => $responseData
            ];

        } catch (\Exception $e) {
            Log::error('Paystack createCustomer failed', [
                'data' => $data,
                'error' => $e->getMessage()
            ]);

            return [
                'success' => false,
                'message' => 'Customer creation failed: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Assign a dedicated virtual account (NUBAN) to a Paystack customer, so
     * bank transfers to it can be auto-matched to that business's wallet.
     */
    public function createDedicatedVirtualAccount($customerCode, array $customerDetails = [])
    {
        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $this->secretKey,
                'Content-Type' => 'application/json',
            ])->post($this->baseUrl . '/dedicated_account', array_merge(
                array_filter($customerDetails, fn ($v) => $v !== null && $v !== ''),
                [
                    'customer' => $customerCode,
                    'preferred_bank' => config('services.paystack.dva_preferred_bank'),
                ]
            ));

            $responseData = $response->json();

            if ($response->successful() && $responseData['status']) {
                return [
                    'success' => true,
                    'data' => $responseData['data'],
                    'message' => $responseData['message'] ?? 'Dedicated virtual account created successfully'
                ];
            }

            return [
                'success' => false,
                'message' => $responseData['message'] ?? 'Failed to create dedicated virtual account',
                'error' => $responseData
            ];

        } catch (\Exception $e) {
            Log::error('Paystack createDedicatedVirtualAccount failed', [
                'customer_code' => $customerCode,
                'error' => $e->getMessage()
            ]);

            return [
                'success' => false,
                'message' => 'Dedicated virtual account creation failed: ' . $e->getMessage()
            ];
        }
    }

    /**
     * NEW: Check transfer status and handle different states
     */
    public function getTransferStatus($transferCode)
    {
        $result = $this->verifyTransfer($transferCode);

        if (!$result['success']) {
            return $result;
        }

        $transfer = $result['data'];
        $status = $transfer['status'] ?? 'unknown';

        return [
            'success' => true,
            'status' => $status,
            'data' => $transfer,
            'is_successful' => in_array($status, ['success', 'pending']),
            'is_failed' => in_array($status, ['failed', 'reversed']),
            'needs_attention' => in_array($status, ['otp', 'pending']),
            'message' => $this->getStatusMessage($status)
        ];
    }

    /**
     * NEW: Get human-readable status message
     */
    private function getStatusMessage($status)
    {
        return match($status) {
            'success' => 'Transfer completed successfully',
            'pending' => 'Transfer is being processed',
            'failed' => 'Transfer failed',
            'reversed' => 'Transfer was reversed',
            'otp' => 'Transfer requires OTP verification from recipient bank',
            default => 'Transfer status unknown'
        };
    }

    /**
     * NEW: Verify webhook signature (for webhook security)
     */
    public function verifyWebhookSignature($payload, $signature)
    {
        $secretKey = $this->secretKey;
        $computedSignature = hash_hmac('sha512', $payload, $secretKey);

        return hash_equals($signature, $computedSignature);
    }

    /**
     * List banks for account validation
     */
    public function listBanks()
    {
        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $this->secretKey,
            ])->get($this->baseUrl . '/bank');

            $responseData = $response->json();

            if ($response->successful() && $responseData['status']) {
                return [
                    'success' => true,
                    'data' => $responseData['data'],
                    'message' => 'Banks retrieved successfully'
                ];
            }

            return [
                'success' => false,
                'message' => $responseData['message'] ?? 'Failed to retrieve banks'
            ];

        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => 'Failed to retrieve banks: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Verify bank account details
     */
    public function verifyAccountNumber($accountNumber, $bankCode)
    {
        try {
            // Debug: Log the secret key (first 10 characters only for security)
            Log::info('PaystackService verifyAccountNumber', [
                'secret_key_preview' => substr($this->secretKey, 0, 10) . '...',
                'secret_key_length' => strlen($this->secretKey),
                'account_number' => $accountNumber,
                'bank_code' => $bankCode
            ]);

            if (empty($this->secretKey)) {
                return [
                    'success' => false,
                    'message' => 'Paystack secret key is not configured'
                ];
            }

            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $this->secretKey,
                'Content-Type' => 'application/json',
            ])->get($this->baseUrl . '/bank/resolve', [
                'account_number' => $accountNumber,
                'bank_code' => $bankCode
            ]);

            $responseData = $response->json();

            // Debug: Log the response
            Log::info('Paystack API Response', [
                'status_code' => $response->status(),
                'response' => $responseData
            ]);

            if ($response->successful() && $responseData['status']) {
                return [
                    'success' => true,
                    'data' => $responseData['data'],
                    'message' => 'Account verification successful'
                ];
            }

            return [
                'success' => false,
                'message' => $responseData['message'] ?? 'Account verification failed'
            ];

        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => 'Account verification failed: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Get wallet balance
     */
    public function getBalance()
    {
        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $this->secretKey,
            ])->get($this->baseUrl . '/balance');

            $responseData = $response->json();

            if ($response->successful() && $responseData['status']) {
                return [
                    'success' => true,
                    'data' => $responseData['data'],
                    'message' => 'Balance retrieved successfully'
                ];
            }

            return [
                'success' => false,
                'message' => $responseData['message'] ?? 'Failed to retrieve balance'
            ];

        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => 'Failed to retrieve balance: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Finalize a transfer with OTP (Paystack)
     */
    public function finalizeTransferWithOtp($transferCode, $otp)
    {
        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $this->secretKey,
                'Content-Type' => 'application/json',
            ])->post($this->baseUrl . '/transfer/finalize_transfer', [
                'transfer_code' => $transferCode,
                'otp' => $otp
            ]);

            $responseData = $response->json();

            if ($response->successful() && $responseData['status']) {
                return [
                    'success' => true,
                    'data' => $responseData['data'] ?? null,
                    'message' => $responseData['message'] ?? 'Transfer finalized successfully'
                ];
            }

            return [
                'success' => false,
                'message' => $responseData['message'] ?? 'Failed to finalize transfer',
                'error' => $responseData
            ];
        } catch (\Exception $e) {
            Log::error('Paystack finalizeTransferWithOtp failed', [
                'transfer_code' => $transferCode,
                'error' => $e->getMessage(),
                'error_class' => get_class($e),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ]);
            return [
                'success' => false,
                'message' => 'Transfer finalization failed: ' . $e->getMessage()
            ];
        }
    }
}
