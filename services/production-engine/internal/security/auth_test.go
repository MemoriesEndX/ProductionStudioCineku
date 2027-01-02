package security

import (
	"net/http/httptest"
	"testing"
)

func TestVerifyInternalToken(t *testing.T) {
	if VerifyInternalToken("", "") {
		t.Fatal("empty token must fail closed")
	}
	if VerifyInternalToken("secret-token-123", "wrong-token-1234") {
		t.Fatal("mismatched token must fail")
	}
	if !VerifyInternalToken("secret-token-123", "secret-token-123") {
		t.Fatal("exact token must pass")
	}
	req := httptest.NewRequest("GET", "/internal/v1/diagnostics", nil)
	if RequireInternalAuth("secret-token-123", req) {
		t.Fatal("missing header must fail")
	}
	req.Header.Set(InternalTokenHeader, "secret-token-123")
	if !RequireInternalAuth("secret-token-123", req) {
		t.Fatal("valid header must pass")
	}
}
