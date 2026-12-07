<?php

use App\Mail\LiabilityUpdated;
use App\Models\IncidentReport;
use App\Models\Role;
use App\Models\User;
use App\Models\UserLiability;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
});

test('assigning liability notifies the liable user via notifications and email', function (string $roleName) {
    $admin = User::factory()->create(['role_id' => Role::firstOrCreate(['role_name' => 'ict_admin'])->id]);
    $liable = User::factory()->create(['role_id' => Role::firstOrCreate(['role_name' => $roleName])->id]);
    $incident = IncidentReport::create(['reported_by' => $admin->id, 'incident_type' => 'Equipment damage', 'incident_description' => 'Damaged monitor', 'status' => 'open']);

    $this->actingAs($admin)->put(route('incidents.update', $incident), [
        'status' => 'under_review', 'liability_user_id' => $liable->id,
        'liability_description' => 'Monitor replacement', 'liability_amount' => '1500.00',
    ])->assertRedirect();
    $liability = UserLiability::where('user_id', $liable->id)->firstOrFail();
    $this->assertDatabaseHas('notifications', [
        'user_id' => $liable->id, 'notification_type' => 'liability',
        'link' => route('notifications.index', [], false),
    ]);
    Mail::assertQueued(LiabilityUpdated::class, fn ($mail) => $mail->hasTo($liable->email) && $mail->liabilityId === $liability->id);
    $this->actingAs($liable)->get('/liabilities')->assertNotFound();
    $this->get(route('incidents.show', $incident))->assertForbidden();
})->with(['student', 'faculty']);

test('liability can be assigned without an amount', function () {
    $admin = User::factory()->create(['role_id' => Role::firstOrCreate(['role_name' => 'ict_admin'])->id]);
    $liable = User::factory()->create();
    $incident = IncidentReport::create(['reported_by' => $admin->id, 'incident_type' => 'Equipment damage', 'incident_description' => 'Monitor', 'status' => 'open']);

    $this->actingAs($admin)
        ->put(route('incidents.update', $incident), [
            'status' => 'under_review',
            'liability_user_id' => (string) $liable->id,
            'liability_description' => 'Monitor replacement',
            'liability_amount' => null,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $liability = UserLiability::where('user_id', $liable->id)->firstOrFail();
    expect($liability->liability_amount)->toBeNull()
        ->and($liability->liability_status)->toBe('pending');
});

test('assignment rejects an invalid amount', function (string $amount, string $errorKey) {
    $admin = User::factory()->create(['role_id' => Role::firstOrCreate(['role_name' => 'ict_admin'])->id]);
    $liable = User::factory()->create();
    $incident = IncidentReport::create(['reported_by' => $admin->id, 'incident_type' => 'Equipment damage', 'incident_description' => 'Monitor', 'status' => 'open']);

    $this->actingAs($admin)
        ->put(route('incidents.update', $incident), [
            'status' => 'under_review',
            'liability_user_id' => (string) $liable->id,
            'liability_description' => 'Monitor replacement',
            'liability_amount' => $amount,
        ])
        ->assertSessionHasErrors($errorKey);

    expect(UserLiability::count())->toBe(0);
    expect($incident->fresh()->status)->toBe('open');
})->with([
    'non numeric amount' => ['1,500.00', 'liability_amount'],
    'negative amount' => ['-1', 'liability_amount'],
]);

test('settlement updates notify the liable user', function (string $status) {
    $admin = User::factory()->create(['role_id' => Role::firstOrCreate(['role_name' => 'ict_admin'])->id]);
    $owner = User::factory()->create();
    $incident = IncidentReport::create(['reported_by' => $admin->id, 'incident_type' => 'Equipment damage', 'incident_description' => 'Monitor', 'status' => 'open']);
    $liability = $incident->userLiabilities()->create(['user_id' => $owner->id, 'liability_status' => 'pending']);

    $this->actingAs($admin)->post(route('incidents.liabilities.resolve', [$incident, $liability]), ['liability_status' => $status])->assertRedirect();
    $this->assertDatabaseHas('notifications', ['user_id' => $owner->id, 'message' => 'Your liability #'.$liability->id.' has been marked '.$status.'.']);
    Mail::assertQueued(LiabilityUpdated::class, 2);
})->with(['settled', 'waived']);

test('liability email renders a link to notifications', function () {
    $mail = new LiabilityUpdated('Juan', 'Assigned liability', 'Damaged monitor', '100.00', 7);
    expect($mail->render())->toContain('Damaged monitor', '100.00', '/notifications');
});
