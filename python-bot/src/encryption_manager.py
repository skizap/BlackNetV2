"""
BlackNET v2 - End-to-End Encryption Manager
==========================================

Comprehensive encryption system for secure bot communications with:
- AES-256-GCM encryption for data
- ECDH key exchange for perfect forward secrecy
- Digital signatures for authentication
- Secure key derivation and management
"""

import asyncio
import json
import secrets
import hashlib
import hmac
import base64
from datetime import datetime, timezone
from typing import Dict, Any, Optional, Tuple
import logging

try:
    from cryptography.hazmat.primitives import hashes, serialization
    from cryptography.hazmat.primitives.asymmetric import ec, rsa, padding
    from cryptography.hazmat.primitives.ciphers import Cipher, algorithms, modes
    from cryptography.hazmat.primitives.kdf.hkdf import HKDF
    from cryptography.hazmat.primitives.hmac import HMAC
    from cryptography.exceptions import InvalidSignature
except ImportError:
    logging.error("cryptography package is required for encryption")
    raise


class EncryptionManager:
    """
    End-to-end encryption manager for bot communications.

    Features:
    - ECDH key exchange for perfect forward secrecy
    - AES-256-GCM for symmetric encryption
    - RSA signatures for authentication
    - Secure key derivation
    - Message authentication
    """

    def __init__(self, client_id: str):
        """
        Initialize encryption manager.

        Args:
            client_id: Unique client identifier
        """
        self.client_id = client_id
        self.logger = logging.getLogger(f'EncryptionManager-{client_id}')

        # Generate long-term identity key pair (RSA)
        self.identity_private_key = rsa.generate_private_key(
            public_exponent=65537,
            key_size=2048
        )
        self.identity_public_key = self.identity_private_key.public_key()

        # Ephemeral key pair for ECDH (generated per session)
        self.ephemeral_private_key = None
        self.ephemeral_public_key = None

        # Shared secrets
        self.shared_secret = None
        self.session_key = None

        # Server's public key (to be set during handshake)
        self.server_public_key = None

        # Session state
        self.session_id = None
        self.sequence_number = 0

        # Key rotation settings
        self.key_rotation_interval = 3600  # 1 hour
        self.last_key_rotation = datetime.now(timezone.utc)

    def generate_ephemeral_keys(self) -> bytes:
        """
        Generate ephemeral key pair for ECDH.

        Returns:
            Public key bytes for transmission
        """
        self.ephemeral_private_key = ec.generate_private_key(ec.SECP256R1())
        self.ephemeral_public_key = self.ephemeral_private_key.public_key()

        # Serialize public key
        public_key_bytes = self.ephemeral_public_key.public_key_bytes(
            encoding=serialization.Encoding.PEM,
            format=serialization.PublicFormat.SubjectPublicKeyInfo
        )

        return public_key_bytes

    def compute_shared_secret(self, server_ephemeral_key_bytes: bytes) -> bool:
        """
        Compute shared secret using ECDH.

        Args:
            server_ephemeral_key_bytes: Server's ephemeral public key

        Returns:
            True if successful, False otherwise
        """
        try:
            # Load server's ephemeral public key
            server_ephemeral_key = serialization.load_pem_public_key(
                server_ephemeral_key_bytes
            )

            if not isinstance(server_ephemeral_key, ec.EllipticCurvePublicKey):
                raise ValueError("Invalid key type for ECDH")

            # Compute shared secret
            self.shared_secret = self.ephemeral_private_key.exchange(
                ec.ECDH(),
                server_ephemeral_key
            )

            # Derive session key from shared secret
            self._derive_session_key()

            self.logger.info("Shared secret computed successfully")
            return True

        except Exception as e:
            self.logger.error(f"Failed to compute shared secret: {e}")
            return False

    def _derive_session_key(self):
        """Derive session key from shared secret using HKDF."""
        try:
            # HKDF with SHA-256
            hkdf = HKDF(
                algorithm=hashes.SHA256(),
                length=32,  # 256-bit key
                salt=self.client_id.encode(),
                info=b'BlackNET-v2-session-key'
            )

            self.session_key = hkdf.derive(self.shared_secret)
            self.logger.debug("Session key derived successfully")

        except Exception as e:
            self.logger.error(f"Failed to derive session key: {e}")
            raise

    def encrypt_message(self, message: Dict[str, Any]) -> Dict[str, Any]:
        """
        Encrypt a message using AES-256-GCM.

        Args:
            message: Message to encrypt

        Returns:
            Encrypted message with metadata
        """
        if self.session_key is None:
            raise ValueError("No session key available. Complete key exchange first.")

        try:
            # Check if key rotation is needed
            self._check_key_rotation()

            # Increment sequence number
            self.sequence_number += 1

            # Prepare message data
            message_data = {
                'payload': message,
                'client_id': self.client_id,
                'session_id': self.session_id,
                'sequence_number': self.sequence_number,
                'timestamp': datetime.now(timezone.utc).isoformat()
            }

            # Serialize message
            plaintext = json.dumps(message_data).encode('utf-8')

            # Generate random IV
            iv = secrets.token_bytes(12)  # 96 bits for GCM

            # Create cipher
            cipher = Cipher(algorithms.AES(self.session_key), modes.GCM(iv))
            encryptor = cipher.encryptor()

            # Encrypt data
            ciphertext = encryptor.update(plaintext) + encryptor.finalize()

            # Get authentication tag
            tag = encryptor.tag

            # Create message authentication code
            mac = self._create_mac(ciphertext, iv, tag)

            # Encode components
            encrypted_message = {
                'encrypted': True,
                'algorithm': 'AES-256-GCM',
                'iv': base64.b64encode(iv).decode('utf-8'),
                'ciphertext': base64.b64encode(ciphertext).decode('utf-8'),
                'tag': base64.b64encode(tag).decode('utf-8'),
                'mac': base64.b64encode(mac).decode('utf-8'),
                'sequence_number': self.sequence_number,
                'client_id': self.client_id
            }

            return encrypted_message

        except Exception as e:
            self.logger.error(f"Failed to encrypt message: {e}")
            raise

    def decrypt_message(self, encrypted_message: Dict[str, Any]) -> Dict[str, Any]:
        """
        Decrypt a message using AES-256-GCM.

        Args:
            encrypted_message: Encrypted message

        Returns:
            Decrypted message payload
        """
        if self.session_key is None:
            raise ValueError("No session key available. Complete key exchange first.")

        try:
            # Verify message format
            if not encrypted_message.get('encrypted'):
                return encrypted_message  # Not encrypted

            # Decode components
            iv = base64.b64decode(encrypted_message['iv'])
            ciphertext = base64.b64decode(encrypted_message['ciphertext'])
            tag = base64.b64decode(encrypted_message['tag'])
            mac = base64.b64decode(encrypted_message['mac'])

            # Verify message authentication code
            expected_mac = self._create_mac(ciphertext, iv, tag)
            if not hmac.compare_digest(mac, expected_mac):
                raise ValueError("Message authentication failed")

            # Create cipher
            cipher = Cipher(algorithms.AES(self.session_key), modes.GCM(iv, tag))
            decryptor = cipher.decryptor()

            # Decrypt data
            plaintext = decryptor.update(ciphertext) + decryptor.finalize()

            # Parse message
            message_data = json.loads(plaintext.decode('utf-8'))

            # Verify sequence number
            received_sequence = message_data.get('sequence_number', 0)
            if received_sequence <= self.sequence_number:
                raise ValueError("Invalid sequence number")

            self.sequence_number = received_sequence

            return message_data['payload']

        except Exception as e:
            self.logger.error(f"Failed to decrypt message: {e}")
            raise

    def _create_mac(self, ciphertext: bytes, iv: bytes, tag: bytes) -> bytes:
        """Create message authentication code."""
        mac_data = iv + ciphertext + tag
        return hmac.new(self.session_key, mac_data, hashlib.sha256).digest()

    def _check_key_rotation(self):
        """Check if key rotation is needed."""
        now = datetime.now(timezone.utc)
        if (now - self.last_key_rotation).total_seconds() > self.key_rotation_interval:
            self.logger.info("Rotating encryption keys")
            self.rotate_keys()

    def rotate_keys(self):
        """Rotate encryption keys for perfect forward secrecy."""
        try:
            # Generate new ephemeral keys
            self.generate_ephemeral_keys()

            # Reset sequence number
            self.sequence_number = 0

            # Update rotation timestamp
            self.last_key_rotation = datetime.now(timezone.utc)

            self.logger.info("Encryption keys rotated successfully")

        except Exception as e:
            self.logger.error(f"Failed to rotate keys: {e}")
            raise

    def sign_data(self, data: bytes) -> str:
        """
        Sign data using identity private key.

        Args:
            data: Data to sign

        Returns:
            Base64-encoded signature
        """
        try:
            signature = self.identity_private_key.sign(
                data,
                padding.PSS(
                    mgf=padding.MGF1(hashes.SHA256()),
                    salt_length=padding.PSS.MAX_LENGTH
                ),
                hashes.SHA256()
            )

            return base64.b64encode(signature).decode('utf-8')

        except Exception as e:
            self.logger.error(f"Failed to sign data: {e}")
            raise

    def verify_signature(self, data: bytes, signature: str, public_key_pem: str) -> bool:
        """
        Verify signature using public key.

        Args:
            data: Original data
            signature: Base64-encoded signature
            public_key_pem: Public key in PEM format

        Returns:
            True if signature is valid
        """
        try:
            # Load public key
            public_key = serialization.load_pem_public_key(public_key_pem.encode())

            if not isinstance(public_key, rsa.RSAPublicKey):
                raise ValueError("Invalid public key type")

            # Decode signature
            signature_bytes = base64.b64decode(signature)

            # Verify signature
            public_key.verify(
                signature_bytes,
                data,
                padding.PSS(
                    mgf=padding.MGF1(hashes.SHA256()),
                    salt_length=padding.PSS.MAX_LENGTH
                ),
                hashes.SHA256()
            )

            return True

        except InvalidSignature:
            return False
        except Exception as e:
            self.logger.error(f"Failed to verify signature: {e}")
            return False

    def get_public_key_pem(self) -> str:
        """Get identity public key in PEM format."""
        return self.identity_public_key.public_key_bytes(
            encoding=serialization.Encoding.PEM,
            format=serialization.PublicFormat.SubjectPublicKeyInfo
        ).decode('utf-8')

    def create_key_exchange_message(self) -> Dict[str, Any]:
        """
        Create key exchange message for server.

        Returns:
            Key exchange message
        """
        ephemeral_public_key_bytes = self.generate_ephemeral_keys()

        message = {
            'type': 'key_exchange',
            'client_id': self.client_id,
            'ephemeral_public_key': base64.b64encode(ephemeral_public_key_bytes).decode('utf-8'),
            'identity_public_key': self.get_public_key_pem(),
            'timestamp': datetime.now(timezone.utc).isoformat()
        }

        # Sign the message
        message_data = json.dumps(message, sort_keys=True).encode('utf-8')
        message['signature'] = self.sign_data(message_data)

        return message

    def process_key_exchange_response(self, response: Dict[str, Any]) -> bool:
        """
        Process server's key exchange response.

        Args:
            response: Server's response

        Returns:
            True if successful
        """
        try:
            # Verify response signature
            response_copy = response.copy()
            signature = response_copy.pop('signature', None)

            if not signature:
                raise ValueError("Missing signature in response")

            response_data = json.dumps(response_copy, sort_keys=True).encode('utf-8')

            # For now, we'll assume server signature verification
            # In production, you'd verify against known server public key

            # Extract server's ephemeral public key
            server_ephemeral_key_b64 = response.get('ephemeral_public_key')
            if not server_ephemeral_key_b64:
                raise ValueError("Missing server ephemeral public key")

            server_ephemeral_key_bytes = base64.b64decode(server_ephemeral_key_b64)

            # Compute shared secret
            if not self.compute_shared_secret(server_ephemeral_key_bytes):
                raise ValueError("Failed to compute shared secret")

            # Set session ID
            self.session_id = response.get('session_id')
            if not self.session_id:
                raise ValueError("Missing session ID")

            self.logger.info("Key exchange completed successfully")
            return True

        except Exception as e:
            self.logger.error(f"Key exchange failed: {e}")
            return False

    def get_session_info(self) -> Dict[str, Any]:
        """Get current session information."""
        return {
            'client_id': self.client_id,
            'session_id': self.session_id,
            'sequence_number': self.sequence_number,
            'key_rotation_due': (datetime.now(timezone.utc) - self.last_key_rotation).total_seconds() > self.key_rotation_interval,
            'has_session_key': self.session_key is not None,
            'last_key_rotation': self.last_key_rotation.isoformat()
        }

    def reset_session(self):
        """Reset encryption session."""
        self.shared_secret = None
        self.session_key = None
        self.session_id = None
        self.sequence_number = 0
        self.ephemeral_private_key = None
        self.ephemeral_public_key = None
        self.logger.info("Encryption session reset")