<?php

test('pwa manifest, service worker, and offline assets are not deployed', function () {
    expect(file_exists(public_path('manifest.webmanifest')))->toBeFalse()
        ->and(file_exists(public_path('push-service-worker.js')))->toBeFalse()
        ->and(file_exists(public_path('offline.html')))->toBeFalse()
        ->and(file_exists(public_path('icons/icon-192.png')))->toBeFalse();
});

test('the root page does not link a web app manifest', function () {
    $this->get('/')
        ->assertOk()
        ->assertDontSee('manifest.webmanifest', false);
});
