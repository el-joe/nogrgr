"""Per-request AI provider credentials (decision #215, #69 rule).

The worker never stores an AI provider key: no setting, no environment variable, no file.
When an endpoint needs a provider (none does today: the scraper and CLIP run locally),
its request body carries a `provider` object built by Laravel's
PythonWorkerClient::providerCredentials() from the Admin > Integrations > AI settings
(decrypted in Laravel). The key is a SecretStr: it is held in memory for that request
only, never echoed in responses and masked in every log line (main.MaskSecrets).
"""

from __future__ import annotations

from pydantic import BaseModel, Field, SecretStr


class ProviderCredentials(BaseModel):
    provider: str = Field(max_length=40)
    base_url: str = Field(max_length=500)
    api_key: SecretStr | None = None
    model: str = Field(max_length=120)

    def headers(self) -> dict[str, str]:
        key = self.api_key.get_secret_value() if self.api_key is not None else ""
        return {"Authorization": f"Bearer {key}"} if key else {}
