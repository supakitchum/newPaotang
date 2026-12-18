<?php

namespace Tests\Feature;

use App\Models\CustomerExternalAuthState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\PartnerStoreFixtures;
use Tests\TestCase;

class StoreReviewPublicAuthGuardTest extends TestCase
{
    use PartnerStoreFixtures, RefreshDatabase;
    private const ID = 'cus_review_abcdefghijkl1234';
    private string $token;
    protected function setUp(): void
    {
        parent::setUp();Http::preventStrayRequests();
        $this->insertActivePartnerTenantWithDomain('par_review','ten_review','review.test');
        $this->token=$this->issueCustomerToken('ten_review',self::ID);
        DB::table('customers')->where('id',self::ID)->update(['phone'=>'0810000123']);
        config(['platform.store_review'=>['enabled'=>true,'tenant_id'=>'ten_review','customer_id'=>self::ID,'phone'=>'0810000123']]);
    }
    public function test_reviewer_cannot_use_public_native_or_browser_routes_to_link_real_provider_accounts(): void
    {
        $before=(array)DB::table('customers')->where('id',self::ID)->first();
        foreach(['line/login','line/native','line/link-phone','google/native','apple/native','social/google/login','social/google/link-phone'] as $path){
            $this->postJson('http://review.test/api/v1/customer/auth/'.$path,['purpose'=>'link','id_token'=>'not-a-real-token'],['Authorization'=>'Bearer '.$this->token])
                ->assertForbidden()->assertJsonPath('error.code','store_review_read_only');
        }
        $this->assertSame($before,(array)DB::table('customers')->where('id',self::ID)->first());
        $this->assertDatabaseCount('customer_social_identities',0);
        $this->assertDatabaseCount('customer_line_identities',0);
        $this->assertDatabaseCount('customer_external_auth_states',0);
        Http::assertNothingSent();
    }
    public function test_reviewer_oauth_callback_state_is_blocked_without_bearer_or_provider_call(): void
    {
        CustomerExternalAuthState::query()->insert(['id'=>'eas_review_test','tenant_id'=>'ten_review','provider'=>'google',
            'state_hash'=>hash('sha256','review-oauth-state'),'status'=>'pending','redirect_uri'=>'https://review.test/api/v1/customer/auth/social/google/callback',
            'expires_at'=>now()->addMinutes(10),'metadata_json'=>json_encode(['purpose'=>'link','link_customer_id'=>self::ID]),'created_at'=>now(),'updated_at'=>now()]);
        $this->getJson('http://review.test/api/v1/customer/auth/social/google/callback?state=review-oauth-state&code=not-a-real-code')
            ->assertForbidden()->assertJsonPath('error.code','store_review_read_only');
        $this->assertDatabaseHas('customer_external_auth_states',['id'=>'eas_review_test','status'=>'pending','consumed_at'=>null]);
        $this->assertDatabaseCount('customer_social_identities',0);Http::assertNothingSent();
    }
    public function test_regular_and_anonymous_provider_requests_keep_the_original_validation(): void
    {
        $token=$this->issueCustomerToken('ten_review','cus_regular');
        $response=$this->postJson('http://review.test/api/v1/customer/auth/social/google/login',['purpose'=>'link'],['Authorization'=>'Bearer '.$token]);
        $this->assertNotSame('store_review_read_only',$response->json('error.code'));
        $this->postJson('http://review.test/api/v1/customer/auth/google/native',['purpose'=>'link'])
            ->assertStatus(503)->assertJsonPath('error.code','provider_not_configured');
        Http::assertNothingSent();
    }
}
