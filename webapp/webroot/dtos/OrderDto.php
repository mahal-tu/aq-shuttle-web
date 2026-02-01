<?php

namespace Cartken\Dtos;

class OrderDto {
  public string $id;
  public int $version;
  public string $trackingCode;
  public string $status;
  public ?string $externalId = null;
  public string $operationId;
  public array $handovers;
  public int $currentHandoverIndex;
  public ?float $latitude = null;
  public ?float $longitude = null;
  public ?string $assignedRobotId = null;
  public ?string $assignedRobotName = null;
  public ?string $assignedRobotColor = null;
  public ?string $assignedCompartmentId = null;
  public array $statusLog;
  public ?bool $testOrder = null;
  public ?string $supportPhoneNumber = null;
  public ?bool $compartmentLocked = null;
  public ?bool $compartmentClosed = null;
  public ?array $robotRoute = null;
  public ?string $abortReason = null;
  public ?string $abortDescription = null;
  public ?string $rejectionReason = null;
  public ?string $rejectionDescription = null;
}
