package cartkenapi

import "time"

type CancelOrderDto struct {
	Reason string `json:"reason"`
}

type HandoverType string

const (
	Pickup   HandoverType = "pickup"
	Dropoff  HandoverType = "dropoff"
	Disposal HandoverType = "disposal"
)

type HandoverDto struct {
	HandoverType           HandoverType `json:"handoverType"`
	Latitude               float64      `json:"latitude"`
	Longitude              float64      `json:"longitude"`
	Address                *string      `json:"address,omitempty"`
	LocationId             *string      `json:"locationId,omitempty"`
	DisplayName            *string      `json:"displayName,omitempty"`
	Phone                  *string      `json:"phone,omitempty"`
	PhoneNotifications     bool         `json:"phoneNotifications,omitempty"`
	PhoneCallNotifications bool         `json:"phoneCallNotifications,omitempty"`
	Email                  *string      `json:"email,omitempty"`
	EmailNotifications     bool         `json:"emailNotifications,omitempty"`
	Comments               *string      `json:"comments,omitempty"`
	PinCode                *string      `json:"pinCode,omitempty"`
	NoLaterThan            *time.Time   `json:"noLaterThan,omitempty"`
	NoEarlierThan          *time.Time   `json:"noEarlierThan,omitempty"`
	RequestedAt            *time.Time   `json:"requestedAt,omitempty"`
	EstimatedArrivalTime   *time.Time   `json:"estimatedArrivalTime,omitempty"`
}

type OrderStatus string

const (
	Created            OrderStatus = "Created"
	Assigned           OrderStatus = "Assigned"
	DrivingToHandover  OrderStatus = "DrivingToHandover"
	WaitingForHandover OrderStatus = "WaitingForHandover"
	Fulfilled          OrderStatus = "Fulfilled"
	Failed             OrderStatus = "Failed"
	Canceled           OrderStatus = "Canceled"
	Rejected           OrderStatus = "Rejected"
)

type OrderStatusLogEntryDto struct {
	Timestamp     time.Time   `json:"timestamp"`
	Status        OrderStatus `json:"status"`
	HandoverIndex int         `json:"handoverIndex"`
	UserId        *string     `json:"userId,omitempty"`
	Comment       *string     `json:"comment,omitempty"`
}

type OrderDto struct {
	ID                    string                   `json:"id"`
	Version               int                      `json:"version"`
	TrackingCode          string                   `json:"trackingCode"`
	Status                OrderStatus              `json:"status"`
	ExternalId            *string                  `json:"externalId,omitempty"`
	OperationId           string                   `json:"operationId"`
	Handovers             []HandoverDto            `json:"handovers"`
	CurrentHandoverIndex  int                      `json:"currentHandoverIndex"`
	Latitude              *float64                 `json:"latitude,omitempty"`
	Longitude             *float64                 `json:"longitude,omitempty"`
	AssignedRobotId       *string                  `json:"assignedRobotId,omitempty"`
	AssignedRobotName     *string                  `json:"assignedRobotName,omitempty"`
	AssignedRobotColor    *string                  `json:"assignedRobotColor,omitempty"`
	AssignedCompartmentId *string                  `json:"assignedCompartmentId,omitempty"`
	StatusLog             []OrderStatusLogEntryDto `json:"statusLog"`
	TestOrder             *bool                    `json:"testOrder,omitempty"`
	SupportPhoneNumber    *string                  `json:"supportPhoneNumber,omitempty"`
	CompartmentLocked     *bool                    `json:"compartmentLocked,omitempty"`
	CompartmentClosed     *bool                    `json:"compartmentClosed,omitempty"`
	RobotRoute            *[][]float64             `json:"robotRoute,omitempty"`
	AbortReason           *string                  `json:"abortReason,omitempty"`
	AbortDescription      *string                  `json:"abortDescription,omitempty"`
	RejectionReason       *string                  `json:"rejectionReason,omitempty"`
	RejectionDescription  *string                  `json:"rejectionDescription,omitempty"`
}

type OrderStatusDto struct {
	ID                   string                   `json:"id"`
	Version              int                      `json:"version"`
	TrackingCode         string                   `json:"trackingCode"`
	Status               OrderStatus              `json:"status"`
	ExternalId           *string                  `json:"externalId,omitempty"`
	OperationId          string                   `json:"operationId"`
	CurrentHandoverIndex int                      `json:"currentHandoverIndex"`
	Handovers            []HandoverDto            `json:"handovers"`
	WebhookURL           string                   `json:"webhookUrl,omitempty"`
	StatusLog            []OrderStatusLogEntryDto `json:"statusLog,omitempty"`
}

type CreateHandoverDto struct {
	// Either address, latitude/longitude (or both) or locationId have to be defined.
	// If latitude/longitude is provided, the address will not be looked up.
	Address   *string  `json:"address,omitempty"`
	Latitude  *float64 `json:"latitude,omitempty"`
	Longitude *float64 `json:"longitude,omitempty"`
	// Lookup a named location and set it as handover location.
	LocationId *string `json:"locationId,omitempty"`
	// The name that will be displayed in frontends.
	DisplayName            *string `json:"displayName,omitempty"`
	Phone                  *string `json:"phone,omitempty"`
	PhoneNotifications     *bool   `json:"phoneNotifications,omitempty"`
	PhoneCallNotifications *bool   `json:"phoneCallNotifications,omitempty"`
	Email                  *string `json:"email,omitempty"`
	EmailCallNotifications *bool   `json:"emailCallNotifications,omitempty"`
	Comments               *string `json:"comments,omitempty"`
	// Explicitly set a specific pin code as numeric string between 1 and 4 characters(will not be overridden).
	PinCode *string `json:"pinCode,omitempty"`
	// Explicitly instruct the robot to open the assigned order compartment on arrival at handover
	OpenCompartmentOnArrival *string `json:"openCompartmentOnArrival,omitempty"`
	// Robot should not arrive at handover before this time.
	// Robot is sent to queue near by in case it would arrive early.
	NoEarlierThan *time.Time `json:"noEarlierThan,omitempty"`
	// Robot is requested to be at the handover at this time.
	RequestedAt *time.Time `json:"requestedAt,omitempty"`
	// Only create order if the handover is estimated to take place before this time.
	NoLaterThan *time.Time `json:"noLaterThan,omitempty"`
	// Require driving durations to this handover to be less than
	MaxDrivingSecondsFromLastHandover *int `json:"maxDrivingSecondsFromLastHandover,omitempty"`
}

type CreateOrderDto struct {
	// An optional freely assignable order id to identify the order in another system.
	ExternalId *string `json:"externalId,omitempty"`
	// The id of the operation that this order shall be created for.
	OperationId string `json:"operationId"`
	// Provide pickup/dropoff information, see below.
	PickupHandover  CreateHandoverDto `json:"pickupHandover"`
	DropoffHandover CreateHandoverDto `json:"dropoffHandover"`
	// A URL that is called with a POST request for all order status updates (a default webhook can be configured per operationif no order-unique webhooks are required).
	WebhookUrl *string `json:"webhookUrl,omitempty"`
	// Set if you want to assign a specific robot rather than "the best available".
	AssignedRobotId *string `json:"assignedRobotId,omitempty"`
	// Set to true, if this order shall be marked as a test order.
	TestOrder *bool `json:"testOrder,omitempty"`
	// Set if you want to assign a specific robot compartment rather than "the best available".
	AssignedCompartmentId *string `json:"assignedCompartmentId,omitempty"`
}

// RobotLocationDto represents a latitude/longitude pair for a robot.
type RobotLocationDto struct {
	Latitude  float64 `json:"latitude"`
	Longitude float64 `json:"longitude"`
}

// RobotDto is the full robot representation used by the robots endpoints.
type RobotDto struct {
	ID                  string           `json:"id"`
	SerialNumber        int              `json:"serialNumber"`
	ShortName           *string          `json:"shortName,omitempty"`
	AssignedOperationId *string          `json:"assignedOperationId,omitempty"`
	ReadyForOrders      *bool            `json:"readyForOrders,omitempty"`
	PictureUrl          *string          `json:"pictureUrl,omitempty"`
	DisplayColor        *string          `json:"displayColor,omitempty"`
	Location            RobotLocationDto `json:"location"`
	Heading             float64          `json:"heading"`
	Velocity            float64          `json:"velocity"`
	IsVirtualRobot      *bool            `json:"isVirtualRobot,omitempty"`
	BatteryPercentage   *float64         `json:"batteryPercentage,omitempty"`
	IsCharging          *bool            `json:"isCharging,omitempty"`
}
