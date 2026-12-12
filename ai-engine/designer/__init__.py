"""Furniture selection and placement engine.

Selects only real catalog products passed in the request: it never
creates, invents or substitutes a product.
"""

from .engine import generate, validate_layout

__all__ = ["generate", "validate_layout"]
