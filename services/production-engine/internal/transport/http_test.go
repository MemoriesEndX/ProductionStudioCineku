package transport

import (
	"context"
	"errors"
	"net/http/httptest"
	"testing"
)

type probe struct{ err error }

func (p probe) Ping(context.Context) error { return p.err }

func TestEndpoints(t *testing.T) {
	for _, tc := range []struct {
		path string
		err  error
		want int
	}{
		{"/health/live", errors.New("down"), 200},
		{"/health/ready", nil, 200},
		{"/health/ready", errors.New("down"), 503},
		{"/version", nil, 200},
	} {
		w := httptest.NewRecorder()
		Router(probe{tc.err}, "test").ServeHTTP(w, httptest.NewRequest("GET", tc.path, nil))
		if w.Code != tc.want || w.Header().Get("X-Request-ID") == "" {
			t.Errorf("%s: %d, headers %v", tc.path, w.Code, w.Header())
		}
	}
}
