package main

import (
	"bytes"
	"crypto/rand"
	"encoding/hex"
	"encoding/json"
	"log"
	"math"
	"net/http"
	"strconv"
	"strings"
	"sync"
	"time"

	"hsbi.de/cartkenapi"
)

const (
	ClientId     = "Cooperation Inc."
	ClientSecret = "geheim"
	OperationId  = "my-cooperation"
)

type OrderData struct {
	Order      cartkenapi.OrderDto
	WebhookUrl *string
}

func generateUUID() string {
	b := make([]byte, 8)
	_, err := rand.Read(b)
	if err != nil {
		log.Fatalf("Error generating random bytes: %v", err)
	}
	return hex.EncodeToString(b)
}

// global data
var orders = make(map[string]OrderData)
var robots = make(map[string]cartkenapi.RobotDto)
var mu sync.Mutex

func seedRobots() {
	var colors = []string{"#cc0000", "#00cc00", "#0000dd", "#dddd00", "#cc00cc", "#00cccc"}
	var pos = []cartkenapi.RobotLocationDto{
		{Latitude: 52.044454, Longitude: 8.485651}, // Velodepo
		{Latitude: 52.04382, Longitude: 8.486584},  // Eiscafe
		{Latitude: 52.042164, Longitude: 8.484106}, // Pflegeheim
	}
	var names = []string{
		"Schlepphild", "Tragmar", "Bringbert", "Rollfriede",
	}
	mu.Lock()
	defer mu.Unlock()
	for i := 1; i <= 3; i++ {
		id := "robot-" + strconv.Itoa(i)
		robots[id] = cartkenapi.RobotDto{
			ID:                  id,
			SerialNumber:        i,
			ShortName:           strPtr(names[i%len(names)]),
			AssignedOperationId: nil,
			ReadyForOrders:      boolPtr(true),
			PictureUrl:          nil,
			DisplayColor:        strPtr(colors[i%len(colors)]),
			Location:            pos[i%len(pos)],
			Heading:             90.0,
			Velocity:            0.0,
			IsVirtualRobot:      boolPtr(true),
			BatteryPercentage:   floatPtr(85.0),
			IsCharging:          boolPtr(false),
		}
	}
}

func strPtr(s string) *string     { return &s }
func boolPtr(b bool) *bool        { return &b }
func floatPtr(f float64) *float64 { return &f }

type AuthRequest struct {
	ClientId     string //client_id
	ClientSecret string //client_secret
	GrantType    string // grant_type
}

type AuthResponse struct {
	AccessToken string `json:"access_token"`
	ExpiresIn   int    `json:"expires_in"`
	TokenType   string `json:"token_type"`
}

var todays_token = generateUUID()

func auth_handler(w http.ResponseWriter, r *http.Request) {
	if err := r.ParseForm(); err != nil {
		http.Error(w, "Invalid form data", http.StatusBadRequest)
		return
	}
	authReq := AuthRequest{
		ClientId:     r.FormValue("client_id"),
		ClientSecret: r.FormValue("client_secret"),
		GrantType:    r.FormValue("grant_type"),
	}
	log.Printf("request for token for client_id=%s, grant_type=%s", authReq.ClientId, authReq.GrantType)
	if authReq.ClientId == ClientId && authReq.ClientSecret == ClientSecret {
		w.Header().Set("Content-Type", "application/json")
		response := AuthResponse{AccessToken: todays_token, ExpiresIn: 60 * 2, TokenType: "Bearer"}
		json.NewEncoder(w).Encode(response)
	} else {
		http.Error(w, "Invalid client credentials", http.StatusUnauthorized)
	}
}

func checkAuth(r *http.Request) bool {
	auth := r.Header.Get("Authorization")
	if auth == "" || !strings.HasPrefix(auth, "Bearer ") {
		return false
	}
	token := strings.TrimPrefix(auth, "Bearer ")
	// TODO: Add real token validation here
	return token == todays_token
}

func main() {
	http.HandleFunc("/token", auth_handler)
	http.HandleFunc("/api/orders", ordersHandler)
	http.HandleFunc("/api/orders/", orderHandler) // Für /api/orders/:order-id/cancel
	http.HandleFunc("/api/robots", robotsHandler)
	http.HandleFunc("/api/robots/", robotHandler)
	log.Println("server listening at http://localhost:8080")
	seedRobots()
	log.Fatal(http.ListenAndServe(":8080", nil))
}

func changeState(order cartkenapi.OrderDto, state cartkenapi.OrderStatus) cartkenapi.OrderDto {
	order.Status = state
	order.StatusLog = append(order.StatusLog,
		cartkenapi.OrderStatusLogEntryDto{Timestamp: time.Now(), Status: state, HandoverIndex: 0})
	return order
}

func convertToHandoverDto(createHandover cartkenapi.CreateHandoverDto, handoverType cartkenapi.HandoverType) cartkenapi.HandoverDto {
	eta := time.Now().UTC().Add(5 * time.Minute)
	handover := cartkenapi.HandoverDto{
		HandoverType:           handoverType,
		Address:                createHandover.Address,
		LocationId:             createHandover.LocationId,
		DisplayName:            createHandover.DisplayName,
		Phone:                  createHandover.Phone,
		PhoneNotifications:     false, // default value
		PhoneCallNotifications: false, // default value
		Email:                  createHandover.Email,
		EmailNotifications:     false, // default value
		Comments:               createHandover.Comments,
		PinCode:                createHandover.PinCode,
		NoEarlierThan:          createHandover.NoEarlierThan,
		RequestedAt:            createHandover.RequestedAt,
		NoLaterThan:            createHandover.NoLaterThan,
		EstimatedArrivalTime:   &eta,
	}

	// use address if latitude and longitude are not specified
	if createHandover.Latitude != nil && createHandover.Longitude != nil {
		handover.Latitude = *createHandover.Latitude
		handover.Longitude = *createHandover.Longitude
	} else if createHandover.LocationId != nil {
		// fixed location Velodepo for now
		handover.Latitude = 52.044454
		handover.Longitude = 8.485651
	}

	// Set boolean values if provided
	if createHandover.PhoneNotifications != nil {
		handover.PhoneNotifications = *createHandover.PhoneNotifications
	}
	if createHandover.PhoneCallNotifications != nil {
		handover.PhoneCallNotifications = *createHandover.PhoneCallNotifications
	}
	if createHandover.EmailCallNotifications != nil {
		handover.EmailNotifications = *createHandover.EmailCallNotifications
	}

	//log.Printf("handover created %v %v", createHandover, handover)
	return handover
}

func sendWebhook(orderData OrderData) {
	if orderData.WebhookUrl == nil {
		return
	}

	jsonData, err := json.Marshal(orderData.Order)
	if err != nil {
		log.Printf("Failed to marshal order data for webhook: %v", err)
		return
	}

	resp, err := http.Post(*orderData.WebhookUrl, "application/json", bytes.NewBuffer(jsonData))
	if err != nil {
		log.Printf("Failed to send webhook to %s: %v", *orderData.WebhookUrl, err)
		return
	}
	defer resp.Body.Close()

	log.Printf("Webhook sent for %s (%s) to %s, status: %d", orderData.Order.ID, orderData.Order.Status, *orderData.WebhookUrl, resp.StatusCode)
}

func nextStep(orderID string) {
	time.Sleep(1 * time.Second)

	mu.Lock()
	defer mu.Unlock()
	orderData, exists := orders[orderID]
	if !exists {
		return
	}
	switch orderData.Order.Status {
	case cartkenapi.Created:
		orderData.Order = changeState(orderData.Order, cartkenapi.Assigned)
		orders[orderID] = orderData
		go nextStep(orderID)
	case cartkenapi.Assigned:
		orderData.Order = changeState(orderData.Order, cartkenapi.DrivingToHandover)
		orderData.Order.CurrentHandoverIndex = 0
		orders[orderID] = orderData
		go nextStep(orderID)
	case cartkenapi.DrivingToHandover:
		robotID := orderData.Order.AssignedRobotId
		if robotID == nil {
			return
		}
		robot, exists := robots[*robotID]
		if !exists {
			return
		}
		handover := orderData.Order.Handovers[orderData.Order.CurrentHandoverIndex]
		curLat := robot.Location.Latitude
		curLon := robot.Location.Longitude
		targetLat := handover.Latitude
		targetLon := handover.Longitude

		dLat := targetLat - curLat
		dLon := targetLon - curLon
		dist := dLat*dLat + dLon*dLon

		if dist <= 0.0001*0.0001 {
			orderData.Order = changeState(orderData.Order, cartkenapi.WaitingForHandover)
			orders[orderID] = orderData
			// snap robot to handover location
			robot.Location.Latitude = targetLat
			robot.Location.Longitude = targetLon
			robots[*robotID] = robot
		} else {
			// move robot towards handover
			step := 0.00005
			distance := math.Sqrt(dist)
			if distance < step {
				step = distance
			}
			if distance > 0 {
				moveLat := curLat + dLat/distance*step
				moveLon := curLon + dLon/distance*step
				robot.Location.Latitude = moveLat
				robot.Location.Longitude = moveLon
				robots[*robotID] = robot
			}
		}
		// schedule next step
		go nextStep(orderID)
	case cartkenapi.WaitingForHandover:
		// schedule another webhook
		go nextStep(orderID)
	default:
		// no more notifications or changes
		return
	}
	//log.Printf("Order %s -> %s", orderID, orders[orderID].Order.Status)

	// Send webhook notification after state change
	go sendWebhook(orderData)
}

func ordersHandler(w http.ResponseWriter, r *http.Request) {
	if !checkAuth(r) {
		http.Error(w, "Unauthorized: Bearer token required", http.StatusUnauthorized)
		return
	}
	switch r.Method {
	case http.MethodPost:
		var createOrderDto cartkenapi.CreateOrderDto
		if err := json.NewDecoder(r.Body).Decode(&createOrderDto); err != nil {
			http.Error(w, err.Error(), http.StatusBadRequest)
			return
		}

		// check prerequisites
		if createOrderDto.OperationId != OperationId {
			http.Error(w, "Operation not allowed", http.StatusForbidden)
			return
		}

		//log.Printf("new order from %v to %v", createOrderDto.PickupHandover, createOrderDto.DropoffHandover)

		mu.Lock()
		defer mu.Unlock()

		var robot *cartkenapi.RobotDto = nil
		// try to use the robot from the request, first
		if createOrderDto.AssignedRobotId != nil {
			if rb, exists := robots[*createOrderDto.AssignedRobotId]; exists && *rb.ReadyForOrders {
				robot = &rb
			}
		}

		// Try to assign an available robot from the robots list
		if robot == nil {
			for _, rb := range robots {
				if rb.ReadyForOrders != nil && *rb.ReadyForOrders {
					robot = &rb
					break
				}
			}
		}

		if robot != nil {
			// geofence for dropoff
			if *createOrderDto.DropoffHandover.Longitude < 8.4806 {
				http.Error(w, "Outside operational area", http.StatusPreconditionFailed)
				return
			}
			if *createOrderDto.DropoffHandover.Longitude > 8.4880 {
				http.Error(w, "Outside operational area", http.StatusPreconditionFailed)
				return
			}
			if *createOrderDto.DropoffHandover.Latitude < 52.0410 {
				http.Error(w, "Outside operational area", http.StatusPreconditionFailed)
				return
			}
			if *createOrderDto.DropoffHandover.Latitude > 52.0455 {
				http.Error(w, "Outside operational area", http.StatusPreconditionFailed)
				return
			}

			// Convert CreateOrderDto to OrderDto
			order := cartkenapi.OrderDto{
				ID:                    generateUUID(),
				Status:                cartkenapi.Created,
				ExternalId:            createOrderDto.ExternalId,
				OperationId:           createOrderDto.OperationId,
				AssignedRobotId:       &robot.ID,
				AssignedRobotName:     robot.ShortName,
				AssignedRobotColor:    robot.DisplayColor,
				AssignedCompartmentId: createOrderDto.AssignedCompartmentId,
				TestOrder:             createOrderDto.TestOrder,
				StatusLog: []cartkenapi.OrderStatusLogEntryDto{
					{Timestamp: time.Now(), Status: cartkenapi.Created},
				},
				// Convert CreateHandoverDto to HandoverDto for pickup and dropoff
				Handovers: []cartkenapi.HandoverDto{
					convertToHandoverDto(createOrderDto.PickupHandover, cartkenapi.Pickup),
					convertToHandoverDto(createOrderDto.DropoffHandover, cartkenapi.Dropoff),
				},
				CurrentHandoverIndex: 0,
			}

			orders[order.ID] = OrderData{
				Order:      order,
				WebhookUrl: createOrderDto.WebhookUrl,
			}

			// update robot state
			robot.ReadyForOrders = boolPtr(false)
			robot.AssignedOperationId = strPtr(order.OperationId)
			robots[robot.ID] = *robot

			w.WriteHeader(http.StatusCreated)
			json.NewEncoder(w).Encode(order)
			log.Printf("order created %v", order.ID)

			go nextStep(order.ID)
		} else {
			http.Error(w, "No available robot", http.StatusPreconditionFailed)
		}

	case http.MethodGet:
		var orderList []cartkenapi.OrderDto
		for _, orderData := range orders {
			orderList = append(orderList, orderData.Order)
		}
		json.NewEncoder(w).Encode(orderList)

	default:
		http.Error(w, "Method not allowed", http.StatusMethodNotAllowed)
	}
}

func orderHandler(w http.ResponseWriter, r *http.Request) {
	if !checkAuth(r) {
		http.Error(w, "Unauthorized: Bearer token required", http.StatusUnauthorized)
		return
	}
	segments := strings.Split(r.URL.Path, "/")
	if len(segments) < 4 {
		http.Error(w, "Invalid URL", http.StatusBadRequest)
		return
	}

	orderID := segments[3]

	if r.Method == http.MethodPost && r.URL.Path == "/api/orders/"+orderID+"/cancel" {
		var cancelDto cartkenapi.CancelOrderDto
		if err := json.NewDecoder(r.Body).Decode(&cancelDto); err != nil {
			http.Error(w, err.Error(), http.StatusBadRequest)
			return
		}

		mu.Lock()
		orderData, exists := orders[orderID]
		if !exists {
			mu.Unlock()
			http.Error(w, "Order not found", http.StatusNotFound)
			return
		}
		orderData.Order = changeState(orderData.Order, cartkenapi.Canceled)
		orders[orderID] = orderData
		go sendWebhook(orderData)
		mu.Unlock()

		// Send webhook notification for cancellation
		go sendWebhook(orderData)

		w.WriteHeader(http.StatusOK)
		json.NewEncoder(w).Encode(orderData.Order)
		log.Printf("order canceled %v", orderData.Order.ID)
	} else if r.Method == http.MethodPost && r.URL.Path == "/api/orders/"+orderID+"/open-compartment" {

		log.Printf("request open compartment %v", orderID)
		mu.Lock()
		orderData, exists := orders[orderID]
		if !exists {
			mu.Unlock()
			http.Error(w, "Order not found", http.StatusNotFound)
			return
		}
		if orderData.Order.Status != cartkenapi.WaitingForHandover {
			mu.Unlock()
			http.Error(w, "Order not in waiting-for-handover state", http.StatusConflict)
			return
		}
		// progress order state
		orderData.Order.CurrentHandoverIndex++
		if orderData.Order.CurrentHandoverIndex < len(orderData.Order.Handovers) {
			orderData.Order = changeState(orderData.Order, cartkenapi.DrivingToHandover)
			go nextStep(orderData.Order.ID)
		} else {
			orderData.Order = changeState(orderData.Order, cartkenapi.Fulfilled)
			if robot, ok := robots[*orderData.Order.AssignedRobotId]; ok {
				robot.AssignedOperationId = nil
				robot.ReadyForOrders = boolPtr(true)
				robots[robot.ID] = robot
			}
		}
		orders[orderID] = orderData
		go sendWebhook(orderData)

		mu.Unlock()

		w.WriteHeader(http.StatusOK)
		json.NewEncoder(w).Encode(orderData.Order)
		log.Printf("order compartment opened %v", orderData.Order.ID)
	} else {
		mu.Lock()
		orderData, exists := orders[orderID]
		mu.Unlock()
		if !exists {
			http.Error(w, "Order not found", http.StatusNotFound)
			return
		}
		json.NewEncoder(w).Encode(orderData.Order)
	}
}

// robotsHandler handles GET /api/robots with optional query filters
func robotsHandler(w http.ResponseWriter, r *http.Request) {
	if !checkAuth(r) {
		http.Error(w, "Unauthorized: Bearer token required", http.StatusUnauthorized)
		return
	}
	if r.Method != http.MethodGet {
		http.Error(w, "Method not allowed", http.StatusMethodNotAllowed)
		return
	}

	// optional query params: assigned-operation-id, is-ready-for-orders
	assignedOp := r.URL.Query().Get("assigned-operation-id")
	isReadyStr := r.URL.Query().Get("is-ready-for-orders")
	var isReady *bool
	if isReadyStr != "" {
		b, err := strconv.ParseBool(isReadyStr)
		if err == nil {
			isReady = &b
		}
	}

	mu.Lock()
	defer mu.Unlock()
	var out []cartkenapi.RobotDto
	for _, rb := range robots {
		if assignedOp != "" && (rb.AssignedOperationId == nil || *rb.AssignedOperationId != assignedOp) {
			continue
		}
		if isReady != nil && (rb.ReadyForOrders == nil || *rb.ReadyForOrders != *isReady) {
			continue
		}
		out = append(out, rb)
	}

	json.NewEncoder(w).Encode(out)
}

// robotHandler handles GET /api/robots/{id}
func robotHandler(w http.ResponseWriter, r *http.Request) {
	if !checkAuth(r) {
		http.Error(w, "Unauthorized: Bearer token required", http.StatusUnauthorized)
		return
	}
	if r.Method != http.MethodGet {
		http.Error(w, "Method not allowed", http.StatusMethodNotAllowed)
		return
	}
	segments := strings.Split(r.URL.Path, "/")
	if len(segments) < 4 {
		http.Error(w, "Invalid URL", http.StatusBadRequest)
		return
	}
	id := segments[3]

	mu.Lock()
	rb, ok := robots[id]
	mu.Unlock()
	if !ok {
		http.Error(w, "Robot not found", http.StatusNotFound)
		return
	}
	json.NewEncoder(w).Encode(rb)
}
