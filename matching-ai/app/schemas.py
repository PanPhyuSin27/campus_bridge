from pydantic import BaseModel, ConfigDict, StrictStr


class ModelMetadata(BaseModel):
    model: str
    revision: str
    runtime: str
    runtime_version: str
    artifact_version: str
    dimensions: int
    input_format: str


class EmbedRequest(BaseModel):
    model_config = ConfigDict(extra="forbid")
    texts: list[StrictStr]


class EmbedResponse(ModelMetadata):
    embeddings: list[list[float]]
