<?php

namespace Cartken\Dtos;

require_once __DIR__ . '/CreateHandoverDto.php';

/**
 * Data Transfer Object for creating an order.
 */
class CreateOrderDto {
  // An optional freely assignable order id to identify the order in another system.
  public ?string $externalId = null;
  // The id of the operation that this order shall be created for.
  public string $operationId;
  // Provide pickup/dropoff information.
  public CreateHandoverDto $pickupHandover;
  public CreateHandoverDto $dropoffHandover;
  // A URL that is called with a POST request for all order status updates.
  public ?string $webhookUrl = null;
  // Set if you want to assign a specific robot rather than "the best available".
  public ?string $assignedRobotId = null;
  // Set to true, if this order shall be marked as a test order.
  #public ?bool $testOrder = null;
  // Set if you want to assign a specific robot compartment rather than "the best available".
  #public ?string $assignedCompartmentId;
}
