<?php

namespace Cartken\Dtos;

class HandoverDto {
  public string $handoverType; // 'pickup', 'dropoff', or 'disposal'
  public float $latitude;
  public float $longitude;
  public ?string $address = null;
  public ?string $locationId = null;
  public ?string $displayName = null;
  public ?string $phone = null;
  public ?bool $phoneNotifications = null;
  public ?bool $phoneCallNotifications = null;
  public ?string $email = null;
  public ?bool $emailNotifications = null;
  public ?string $comments = null;
  public ?string $pinCode = null;
  public ?\DateTime $noLaterThan = null;
  public ?\DateTime $noEarlierThan = null;
  public ?\DateTime $requestedAt = null;
  public ?\DateTime $estimatedArrivalTime = null;
}
