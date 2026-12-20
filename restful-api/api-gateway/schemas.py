from __future__ import annotations

from datetime import date
from typing import Literal
from pydantic import BaseModel, Field, model_validator


class PatientLookupRequest(BaseModel):
    national_id: str | None = Field(default=None, min_length=1, max_length=50)
    email: str | None = Field(default=None, min_length=3, max_length=255)

    @model_validator(mode="after")
    def require_one_identifier(self) -> "PatientLookupRequest":
        if not self.national_id and not self.email:
            raise ValueError("Provide either national_id or email.")
        return self


class PatientPatchRequest(BaseModel):
    name: str | None = Field(default=None, min_length=1, max_length=255)
    surname: str | None = Field(default=None, min_length=1, max_length=255)
    gender: Literal["male", "female", "other"] | None = None
    birth_date: date | None = None
    nationality: str | None = Field(default=None, min_length=2, max_length=2)
    national_id: str | None = Field(default=None, min_length=1, max_length=50)
    full_address: str | None = Field(default=None, min_length=1, max_length=255)
    phone: str | None = Field(default=None, min_length=5, max_length=16)

    @model_validator(mode="after")
    def require_at_least_one_field(self) -> "PatientPatchRequest":
        if not any(
            getattr(self, field) is not None
            for field in (
                "name",
                "surname",
                "gender",
                "birth_date",
                "nationality",
                "national_id",
                "full_address",
                "phone",
            )
        ):
            raise ValueError("Provide at least one demographic or address field to update.")
        return self


class DepartmentCreateRequest(BaseModel):
    hospital_id: int = Field(ge=1)
    department_key: str = Field(min_length=1, max_length=100)
