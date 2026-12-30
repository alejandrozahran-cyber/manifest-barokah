<?php

namespace Tests\Feature;

use App\Models\IdempotencyKey;
use App\Models\TourLeaderReport;
use App\Models\User;
use App\Support\Idempotency;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AuditIdempotencyAmbiguousFailureTest extends TestCase
{
    use RefreshDatabase;

    private function request(User $leader, string $key): Request
    {
        $request = Request::create('/api/audit-fixture', 'POST', ['trip_name' => 'AUDIT-TEST']);
        $request->headers->set('Idempotency-Key', $key);
        $request->setUserResolver(fn () => $leader);

        return $request;
    }

    private function report(User $leader): void
    {
        TourLeaderReport::create([
            'user_id' => $leader->id,
            'report_date' => now()->toDateString(),
            'trip_name' => 'AUDIT-TEST',
        ]);
    }

    public function test_mutation_then_exception_keeps_reservation(): void
    {
        $leader = User::factory()->tourLeader()->create();
        $req = $this->request($leader, 'exception-after-commit');
        try {
            Idempotency::api($req, 'audit-ambiguous', function () use ($leader) {
                $this->report($leader);
                throw new \RuntimeException('AUDIT-TEST response failed after database write');
            });
            $this->fail('Exception must propagate.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('AUDIT-TEST', $e->getMessage());
        }
        $this->assertSame(1, TourLeaderReport::count());
        $this->assertDatabaseHas('idempotency_keys', [
            'scope' => 'audit-ambiguous', 'key' => 'exception-after-commit', 'response_status' => 0,
        ]);

        $repeat = Idempotency::api($req, 'audit-ambiguous', function () use ($leader) {
            $this->report($leader);

            return response()->json([], 201);
        });
        $this->assertSame(409, $repeat->getStatusCode());
        $this->assertSame(1, TourLeaderReport::count());
    }

    public function test_mutation_then_500_keeps_reservation(): void
    {
        $leader = User::factory()->tourLeader()->create();
        $req = $this->request($leader, '500-after-commit');
        $response = Idempotency::api($req, 'audit-ambiguous', function () use ($leader) {
            $this->report($leader);

            return response()->json(['message' => 'AUDIT-TEST'], 500);
        });
        $this->assertSame(500, $response->getStatusCode());
        $this->assertSame(1, TourLeaderReport::count());
        $this->assertDatabaseHas('idempotency_keys', [
            'scope' => 'audit-ambiguous', 'key' => '500-after-commit', 'response_status' => 0,
        ]);

        $repeat = Idempotency::api($req, 'audit-ambiguous', function () use ($leader) {
            $this->report($leader);

            return response()->json([], 201);
        });
        $this->assertSame(409, $repeat->getStatusCode());
        $this->assertSame(1, TourLeaderReport::count());
    }

    public function test_explicit_validation_response_or_exception_releases_reservation(): void
    {
        $leader = User::factory()->tourLeader()->create();
        $req = $this->request($leader, 'validation-response');
        $response = Idempotency::api($req, 'audit-validation',
            fn () => response()->json(['message' => 'AUDIT-TEST'], 422));
        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame(0, IdempotencyKey::count());

        try {
            Idempotency::api($req, 'audit-validation', function () {
                throw ValidationException::withMessages(['trip_name' => 'AUDIT-TEST']);
            });
            $this->fail('ValidationException must propagate.');
        } catch (ValidationException) {
            $this->assertSame(0, IdempotencyKey::count());
        }

        $repeat = Idempotency::api($req, 'audit-validation', function () use ($leader) {
            $this->report($leader);

            return response()->json([], 201);
        });
        $this->assertSame(201, $repeat->getStatusCode());
        $this->assertSame(1, TourLeaderReport::count());
    }
}
