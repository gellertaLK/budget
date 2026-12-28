<?php

namespace Tests\Concerns;

use Tests\TestCase;

/**
 * Points the Enable Banking client at a throwaway RSA key and test config, so tests can
 * fake the API with Http::fake. Laravel runs setUp/tearDown<TraitName> automatically.
 *
 * @mixin TestCase
 */
trait FakesEnableBanking
{
    protected string $enableBankingKeyPath;

    protected string $enableBankingPublicKey;

    protected function setUpFakesEnableBanking(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $private);
        $this->enableBankingPublicKey = openssl_pkey_get_details($key)['key'];

        $this->enableBankingKeyPath = storage_path('framework/testing/eb-test-'.bin2hex(random_bytes(4)).'.pem');
        @mkdir(dirname($this->enableBankingKeyPath), 0777, true);
        file_put_contents($this->enableBankingKeyPath, $private);

        config([
            'services.enablebanking.base_url' => 'https://api.enablebanking.com',
            'services.enablebanking.app_id' => 'test-app-id',
            'services.enablebanking.key_path' => $this->enableBankingKeyPath,
        ]);
    }

    protected function tearDownFakesEnableBanking(): void
    {
        @unlink($this->enableBankingKeyPath);
    }
}
