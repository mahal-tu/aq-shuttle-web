<?php

namespace AQS\Dtos;


/**
 * RobotViewDto is the full robot representation used by the robots endpoints.
 */
class RobotViewDto {
  public string $id;
  public ?string $shortName = null;
  public float $latitude;
  public float $longitude;
  public ?bool $readyForOrders = null;
  public ?string $pictureUrl = null;
  public ?string $displayColor = null;
  public float $heading;
  public ?string $orderState = null;
}
