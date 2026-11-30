<?php

namespace App\Livewire\Forms;

use App\Models\Order;
use App\Rules\BangladeshMobile;
use App\Services\Admin\OrderPasteParser;
use App\Services\Storefront\AddressLocationGuesser;
use App\Support\PhoneNumber;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Livewire\Form;

class AdminOrderFormState extends Form
{
    public string $name = '';

    public string $phone = '';

    public string $address = '';

    public string $orderDate = '';

    public ?int $cityId = null;

    public ?int $areaId = null;

    public string $paymentMethod = 'cod';

    public string $adminNote = '';

    public string $courierNote = '';

    public string $customerNote = '';

    public bool $isExchange = false;

    public ?int $exchangeOfOrderId = null;

    public string $deliveryCharge = '0';

    public string $courierChargeInput = '0';

    /**
     * @var list<array{key:string,type:string,label:string,amount:string,coupon_id:?int,coupon_code:?string,locked:bool}>
     */
    public array $adjustmentLines = [];

    public string $couponCodeInput = '';

    /**
     * @var array<int, array{product_id:int,name:string,quantity:int,price:float,purchase_price:float,line_total:float,product_image:?string,stock_quantity:int}>
     */
    public array $lines = [];

    /**
     * Get validation rules for order state.
     *
     * @return array<string, mixed>
     */
    public function rules(?Order $order = null): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:32', new BangladeshMobile],
            'address' => ['required', 'string', 'max:500'],
            'orderDate' => [
                'required',
                'date_format:Y-m-d',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    try {
                        $date = Carbon::createFromFormat('Y-m-d', (string) $value, 'Asia/Dhaka')->startOfDay();
                    } catch (\Throwable) {
                        $fail('Enter a valid order date.');

                        return;
                    }

                    if ($date->gt(now('Asia/Dhaka')->startOfDay())) {
                        $fail('Order date cannot be in the future.');
                    }
                },
            ],
            'cityId' => ['nullable', 'integer', 'exists:cities,id'],
            'areaId' => ['nullable', 'integer', 'exists:areas,id'],
            'paymentMethod' => ['required', 'string', 'max:32'],
            'adminNote' => ['nullable', 'string', 'max:5000'],
            'courierNote' => ['nullable', 'string', 'max:5000'],
            'customerNote' => ['nullable', 'string', 'max:2000'],
            'isExchange' => ['boolean'],
            'exchangeOfOrderId' => [
                'nullable',
                'integer',
                'exists:orders,id',
                function (string $attribute, mixed $value, \Closure $fail) use ($order): void {
                    if ($value === null || $value === '') {
                        return;
                    }

                    if ($order && (int) $value === (int) $order->id) {
                        $fail('An exchange cannot link to itself.');
                    }
                },
            ],
            'deliveryCharge' => ['required', 'integer', 'min:0'],
            'courierChargeInput' => ['nullable', 'integer', 'min:0'],
            'adjustmentLines' => ['array'],
            'adjustmentLines.*.type' => ['required', 'in:charge,discount,coupon'],
            'adjustmentLines.*.label' => ['nullable', 'string', 'max:120'],
            'adjustmentLines.*.amount' => ['nullable', 'integer', 'min:0'],
            'couponCodeInput' => ['nullable', 'string', 'max:64'],
            'lines' => ['array'],
            'lines.*.quantity' => ['required', 'integer', 'min:1'],
        ];
    }

    /**
     * Clean and normalize phone, name, and address.
     */
    public function normalizeCustomerFields(?OrderPasteParser $pasteParser = null): void
    {
        $this->name = trim($this->name);
        $this->phone = trim($this->phone);
        $this->address = trim($this->address);

        if ($this->phone === '') {
            return;
        }

        $pasteParser ??= app(OrderPasteParser::class);

        if ($pasteParser->looksLikePasteBlock($this->phone)) {
            $parsed = $pasteParser->parse($this->phone);
            if (! empty($parsed['name']) && $this->name === '') {
                $this->name = $parsed['name'];
            }
            if (! empty($parsed['phone'])) {
                $this->phone = $parsed['phone'];
            }
            if (! empty($parsed['address']) && $this->address === '') {
                $this->address = $parsed['address'];
            }

            $this->name = trim($this->name);
            $this->phone = trim($this->phone);
            $this->address = trim($this->address);

            return;
        }

        $extracted = PhoneNumber::extractFirstBangladeshMobile($this->phone);
        if ($extracted) {
            $this->phone = $extracted;
        }
    }

    /**
     * Apply or strip exchange parcel prefix on notes and addresses.
     */
    public function applyExchangePrefix(string $text, bool $enabled): string
    {
        $prefix = '[EXCHANGE PARCEL]';
        $without = $text;

        if (preg_match('/^\s*'.preg_quote($prefix, '/').'\s*/u', $text, $matches)) {
            $without = substr($text, strlen($matches[0]));
        }

        if (! $enabled) {
            return $without;
        }

        return $without === '' ? $prefix : $prefix.' '.$without;
    }

    /**
     * Resolve the placed_at UTC timestamp from Bangladesh calendar date.
     */
    public function resolvePlacedAt(string $orderDate, ?Order $order = null): CarbonInterface
    {
        $dhaka = 'Asia/Dhaka';
        $selected = Carbon::createFromFormat('Y-m-d', $orderDate, $dhaka)->startOfDay();
        $today = now($dhaka)->startOfDay();

        if ($selected->equalTo($today)) {
            if ($order?->placed_at && $order->placed_at->timezone($dhaka)->toDateString() === $orderDate) {
                return $order->placed_at;
            }

            return now();
        }

        return $selected->copy()->setTime(12, 0, 0)->utc();
    }

    /**
     * Guess location from address string using AddressLocationGuesser.
     *
     * @return array{city_id: int, area_id: int, label: string}|null
     */
    public function guessLocation(string $address, ?AddressLocationGuesser $guesser = null): ?array
    {
        $guesser ??= app(AddressLocationGuesser::class);

        return $guesser->guess($address);
    }
}
