package messaging

import (
	"context"
	"errors"
	"fmt"
	"net/url"
	"sync"
	"time"

	amqp "github.com/rabbitmq/amqp091-go"
)

const (
	ExchangeStudioEvents       = "cineku.studio.events"
	ExchangeProcessingCommands = "cineku.processing.commands"
	ExchangeEngineResults      = "cineku.engine.results"
	ExchangeDLX                = "cineku.dlx"

	QueueProcessingRequests = "engine.processing.requests"
	QueueProcessingRetry    = "engine.processing.retry"
	QueueAnalyticsEvents    = "engine.analytics.events"
	QueueStudioResults      = "studio.processing.results"
	QueueDLQ                = "cineku.dlq"

	RoutingKeyDead = "dead"
)

type Config struct {
	Host  string
	Port  string
	User  string
	Pass  string
	VHost string
}

func (c Config) URL() string {
	vhost := c.VHost
	if vhost == "" {
		vhost = "/"
	}
	u := &url.URL{
		Scheme: "amqp",
		User:   url.UserPassword(c.User, c.Pass),
		Host:   fmt.Sprintf("%s:%s", c.Host, c.Port),
		Path:   vhost,
	}
	return u.String()
}

type Client struct {
	cfg      Config
	mu       sync.Mutex
	conn     *amqp.Connection
	pubCh    *amqp.Channel
	confirms chan amqp.Confirmation
}

func NewClient(cfg Config) *Client {
	return &Client{cfg: cfg}
}

func (c *Client) Connect(ctx context.Context) error {
	c.mu.Lock()
	defer c.mu.Unlock()
	if c.conn != nil && !c.conn.IsClosed() {
		return nil
	}
	if c.cfg.Host == "" || c.cfg.Port == "" {
		return errors.New("rabbitmq host/port missing")
	}
	conn, err := amqp.DialConfig(c.cfg.URL(), amqp.Config{
		Heartbeat: 15 * time.Second,
		Dial:      amqp.DefaultDial(5 * time.Second),
	})
	if err != nil {
		return err
	}
	ch, err := conn.Channel()
	if err != nil {
		_ = conn.Close()
		return err
	}
	if err := DeclareTopology(ch); err != nil {
		_ = ch.Close()
		_ = conn.Close()
		return err
	}
	if err := ch.Confirm(false); err != nil {
		_ = ch.Close()
		_ = conn.Close()
		return err
	}
	c.conn = conn
	c.pubCh = ch
	c.confirms = ch.NotifyPublish(make(chan amqp.Confirmation, 64))
	return nil
}

func (c *Client) Ping(ctx context.Context) error {
	c.mu.Lock()
	defer c.mu.Unlock()
	if c.conn != nil && !c.conn.IsClosed() {
		return nil
	}
	return errors.New("rabbitmq disconnected")
}

func (c *Client) Close() {
	c.mu.Lock()
	defer c.mu.Unlock()
	if c.pubCh != nil {
		_ = c.pubCh.Close()
		c.pubCh = nil
	}
	if c.conn != nil {
		_ = c.conn.Close()
		c.conn = nil
	}
}

func (c *Client) NewConsumerChannel(prefetch int) (*amqp.Channel, error) {
	c.mu.Lock()
	conn := c.conn
	c.mu.Unlock()
	if conn == nil || conn.IsClosed() {
		return nil, errors.New("rabbitmq not connected")
	}
	ch, err := conn.Channel()
	if err != nil {
		return nil, err
	}
	if err := DeclareTopology(ch); err != nil {
		_ = ch.Close()
		return nil, err
	}
	if prefetch <= 0 {
		prefetch = 4
	}
	if err := ch.Qos(prefetch, 0, false); err != nil {
		_ = ch.Close()
		return nil, err
	}
	return ch, nil
}

// PublishConfirmed sends a persistent message and waits for RabbitMQ publisher confirmation.
// Returns an error if the broker NACKs or the confirmation times out.
func (c *Client) PublishConfirmed(ctx context.Context, exchange, routingKey string, body []byte, messageID, correlationID, contentType string) error {
	c.mu.Lock()
	defer c.mu.Unlock()
	if c.pubCh == nil || c.conn == nil || c.conn.IsClosed() {
		return errors.New("rabbitmq publisher channel unavailable")
	}
	if contentType == "" {
		contentType = "application/json"
	}
	err := c.pubCh.PublishWithContext(ctx, exchange, routingKey, true, false, amqp.Publishing{
		ContentType:   contentType,
		DeliveryMode:  amqp.Persistent,
		MessageId:     messageID,
		CorrelationId: correlationID,
		Timestamp:     time.Now().UTC(),
		Body:          body,
	})
	if err != nil {
		return err
	}
	select {
	case confirm, ok := <-c.confirms:
		if !ok {
			return errors.New("publisher confirm channel closed")
		}
		if !confirm.Ack {
			return errors.New("broker negatively acknowledged published message")
		}
		return nil
	case <-ctx.Done():
		return ctx.Err()
	case <-time.After(10 * time.Second):
		return errors.New("publisher confirmation timed out")
	}
}

// DeclareTopology idempotently declares all durable exchanges, queues, retries, and DLQ bindings.
func DeclareTopology(ch *amqp.Channel) error {
	exchanges := []struct {
		name string
		kind string
	}{
		{ExchangeStudioEvents, "topic"},
		{ExchangeProcessingCommands, "topic"},
		{ExchangeEngineResults, "topic"},
		{ExchangeDLX, "direct"},
	}
	for _, ex := range exchanges {
		if err := ch.ExchangeDeclare(ex.name, ex.kind, true, false, false, false, nil); err != nil {
			return fmt.Errorf("declare exchange %s: %w", ex.name, err)
		}
	}

	if _, err := ch.QueueDeclare(QueueDLQ, true, false, false, false, nil); err != nil {
		return fmt.Errorf("declare dlq: %w", err)
	}
	if err := ch.QueueBind(QueueDLQ, RoutingKeyDead, ExchangeDLX, false, nil); err != nil {
		return fmt.Errorf("bind dlq: %w", err)
	}

	dlArgs := amqp.Table{
		"x-dead-letter-exchange":    ExchangeDLX,
		"x-dead-letter-routing-key": RoutingKeyDead,
	}

	if _, err := ch.QueueDeclare(QueueProcessingRequests, true, false, false, false, dlArgs); err != nil {
		return fmt.Errorf("declare %s: %w", QueueProcessingRequests, err)
	}
	for _, rk := range []string{"media.processing.requested", "media.processing.cancel_requested"} {
		if err := ch.QueueBind(QueueProcessingRequests, rk, ExchangeProcessingCommands, false, nil); err != nil {
			return fmt.Errorf("bind %s %s: %w", QueueProcessingRequests, rk, err)
		}
	}

	retryArgs := amqp.Table{
		"x-message-ttl":          int32(15000),
		"x-dead-letter-exchange": ExchangeProcessingCommands,
	}
	if _, err := ch.QueueDeclare(QueueProcessingRetry, true, false, false, false, retryArgs); err != nil {
		return fmt.Errorf("declare %s: %w", QueueProcessingRetry, err)
	}

	if _, err := ch.QueueDeclare(QueueAnalyticsEvents, true, false, false, false, dlArgs); err != nil {
		return fmt.Errorf("declare %s: %w", QueueAnalyticsEvents, err)
	}
	if err := ch.QueueBind(QueueAnalyticsEvents, "#", ExchangeStudioEvents, false, nil); err != nil {
		return fmt.Errorf("bind %s: %w", QueueAnalyticsEvents, err)
	}

	if _, err := ch.QueueDeclare(QueueStudioResults, true, false, false, false, dlArgs); err != nil {
		return fmt.Errorf("declare %s: %w", QueueStudioResults, err)
	}
	for _, rk := range []string{"media.processing.#", "derived.artifact.#"} {
		if err := ch.QueueBind(QueueStudioResults, rk, ExchangeEngineResults, false, nil); err != nil {
			return fmt.Errorf("bind %s %s: %w", QueueStudioResults, rk, err)
		}
	}
	return nil
}
