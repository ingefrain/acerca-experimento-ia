<?php
namespace Tests\Feature;

// Repeat existing public-card/privacy/visit invariants with demo decoration enabled.
class SiteDemoLoyaltyTest extends LoyaltyPublicPortalTest
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['acerca.site_mode' => 'demo']);
    }
}
