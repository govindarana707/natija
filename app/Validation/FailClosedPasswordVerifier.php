<?php

namespace App\Validation;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Validation\NotPwnedVerifier;
use Illuminate\Validation\ValidationException;

class FailClosedPasswordVerifier extends NotPwnedVerifier
{
    protected function search($hashPrefix)
    {
        try {
            $response = $this->factory->withHeaders(['Add-Padding' => 'true'])
                ->connectTimeout(3)->timeout(5)->get('https://api.pwnedpasswords.com/range/'.$hashPrefix);
        } catch (ConnectionException) {
            $this->unavailable();
        }
        if (! $response->successful()) {
            $this->unavailable();
        }
        $rows = collect(preg_split('/\r?\n/', trim($response->body())));
        if ($rows->isEmpty() || $rows->contains(fn ($row) => ! preg_match('/\A[A-F0-9]{35}:[0-9]+\z/', $row))) {
            $this->unavailable();
        }

        return $rows;
    }

    private function unavailable(): never
    {
        throw ValidationException::withMessages(['password' => 'Password safety verification is unavailable. Please try again later.']);
    }
}
