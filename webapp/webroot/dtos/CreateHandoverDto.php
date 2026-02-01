<?php

namespace Cartken\Dtos;

/**
 * Data Transfer Object for creating a handover.
 */
class CreateHandoverDto {
  // Either address, latitude/longitude (or both) or locationId have to be defined.
  #public ?string $address = null;
  public ?float $latitude = null;
  public ?float $longitude = null;
  // Lookup a named location and set it as handover location.
  public ?string $locationId = null;
  // The name that will be displayed in frontends.
  public ?string $displayName = null;
  #public ?string $phone = null;
  #public ?bool $phoneNotifications = null;
  #public ?bool $phoneCallNotifications = null;
  #public ?string $email = null;
  #public ?bool $emailCallNotifications = null;
  #public ?string $comments = null;
  // Explicitly set a specific pin code as numeric string between 1 and 4 characters (will not be overridden).
  public ?string $pinCode = null;
  // Explicitly instruct the robot to open the assigned order compartment on arrival at handover
  #public ?string $openCompartmentOnArrival = null;
  // Robot should not arrive at handover before this time. (ISO 8601 string)
  #public ?string $noEarlierThan = null;
  // Robot is requested to be at the handover at this time. (ISO 8601 string)
  #public ?string $requestedAt = null;
  // Only create order if the handover is estimated to take place before this time. (ISO 8601 string)
  #public ?string $noLaterThan = null;
  // Require driving durations to this handover to be less than
  #public ?int $maxDrivingSecondsFromLastHandover = null;
}
