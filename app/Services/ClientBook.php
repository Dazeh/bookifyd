<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Shop;

/**
 * The shop's clients, looked up by email, phone or (when that's all there is) name,
 * so an import never adds the same person twice.
 */
class ClientBook
{
    private array $byEmail = [];

    private array $byPhone = [];

    private array $byName = [];

    public function __construct(private Shop $shop)
    {
        Customer::where('shop_id', $shop->id)->get()->each(fn (Customer $c) => $this->remember($c));
    }

    /** @return array{0: Customer, 1: 'created'|'updated'|'skipped'} */
    public function findOrCreate(array $person, bool $dryRun): array
    {
        $phone = self::phoneKey($person['phone']);
        $found = ($person['email'] ? ($this->byEmail[$person['email']] ?? null) : null)
            ?? ($phone ? ($this->byPhone[$phone] ?? null) : null)
            ?? (! $person['email'] && ! $phone ? ($this->byName[mb_strtolower($person['name'])] ?? null) : null);

        if ($found) {
            $fill = array_filter([
                'email' => ! $found->email && $person['email'] && ! isset($this->byEmail[$person['email']]) ? $person['email'] : null,
                'phone' => ! $found->phone ? $person['phone'] : null,
                'notes' => ! $found->notes ? ($person['notes'] ?? null) : null,
            ]);
            if (! empty($person['marketing_opt_in']) && ! $found->marketing_opt_in) {
                $fill['marketing_opt_in'] = true;
            }
            if (! $fill) {
                return [$found, 'skipped'];
            }
            if (! $dryRun) {
                $found->update($fill);
            } else {
                $found->fill($fill);
            }
            $this->remember($found);

            return [$found, 'updated'];
        }

        $customer = new Customer([
            'name' => $person['name'],
            'email' => $person['email'],
            'phone' => $person['phone'],
            'notes' => isset($person['notes']) ? mb_substr($person['notes'], 0, 2000) : null,
            'marketing_opt_in' => (bool) ($person['marketing_opt_in'] ?? false),
        ]);
        $customer->shop_id = $this->shop->id;
        if (! $dryRun) {
            $customer->save();
        }
        $this->remember($customer);

        return [$customer, 'created'];
    }

    private function remember(Customer $customer): void
    {
        if ($customer->email) {
            $this->byEmail[strtolower($customer->email)] ??= $customer;
        }
        if ($key = self::phoneKey($customer->phone)) {
            $this->byPhone[$key] ??= $customer;
        }
        $this->byName[mb_strtolower(trim($customer->name))] ??= $customer;
    }

    /** "+44 7700 900123" and "07700900123" are the same number. */
    public static function phoneKey(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);
        if (str_starts_with($digits, '44')) {
            $digits = '0'.substr($digits, 2);
        }

        return strlen($digits) >= 7 ? $digits : null;
    }
}
