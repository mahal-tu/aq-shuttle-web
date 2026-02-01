<?php

namespace Cartken\Dtos;

/**
 * RobotLocationDto represents a latitude/longitude pair for a robot.
 */
class RobotLocationDto {
  public float $latitude;
  public float $longitude;
}

/**
 * RobotDto is the full robot representation used by the robots endpoints.
 */
class RobotDto {
  public string $id;
  public int $serialNumber;
  public ?string $shortName = null;
  public ?string $assignedOperationId = null;
  public ?bool $readyForOrders = null;
  public ?string $pictureUrl = null;
  public ?string $displayColor = null;
  public RobotLocationDto $location;
  public float $heading;
  public float $velocity;
  public ?bool $isVirtualRobot = null;
  public ?float $batteryPercentage = null;
  public ?bool $isCharging = null;
}
