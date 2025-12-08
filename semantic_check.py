"""
Advanced PDF Plagiarism Detection Tool - Frontend Integration Version
Multi-layered detection using n-gram fingerprinting, semantic embeddings, and vector database

Usage:
    python semantic_check.py target.pdf reference1.pdf reference2.pdf reference3.pdf ...
"""

import random
import colorsys
import pymupdf as fitz
from PIL import Image, ImageDraw
import io

import os
import re
import sys
import json
from pathlib import Path
from typing import List, Dict, Tuple, Set
from collections import defaultdict
import numpy as np
from sentence_transformers import SentenceTransformer
import PyPDF2
from reportlab.lib.pagesizes import letter
from reportlab.lib.colors import HexColor
from reportlab.pdfgen import canvas
from reportlab.lib.units import inch
from difflib import SequenceMatcher
import chromadb
from chromadb.config import Settings
import hashlib
import nltk
from nltk.tokenize import sent_tokenize, word_tokenize
from nltk.util import ngrams
import torch

import imagehash
from PIL import Image
import camelot  # For table extraction
import tabula  # Alternative for table extraction

# Download NLTK data if needed
try:
    nltk.data.find('tokenizers/punkt')
except LookupError:
    print("Downloading NLTK punkt tokenizer...")
    nltk.download('punkt')

# ============================================================================
# CONFIGURATION
# ============================================================================

class DetectionConfig:
    """Configuration for plagiarism detection thresholds and parameters."""
    
    # N-gram based thresholds
    CHAR_NGRAM_SIZE = 16
    WORD_NGRAM_SIZE = 5
    LEXICAL_THRESHOLD_HIGH = 0.85
    LEXICAL_THRESHOLD_MEDIUM = 0.70
    LEXICAL_THRESHOLD_LOW = 0.60
    
    # Semantic thresholds
    SEMANTIC_THRESHOLD_HIGH = 0.80
    SEMANTIC_THRESHOLD_MEDIUM = 0.70
    SEMANTIC_THRESHOLD_LOW = 0.60
    
    # Sentence processing
    MIN_SENTENCE_LENGTH = 10
    MIN_CHUNK_WORDS = 5
    
    # Fingerprinting
    FINGERPRINT_DENSITY = 3
    
    # Color scheme for severity levels
    COLORS = {
        'high': '#FF6B6B',
        'medium': '#FFA500',
        'low': '#FFD700',
        'minimal': '#90EE90'
    }
    
    # NEW: Dynamic color generation instead of fixed list
    @staticmethod
    def generate_distinct_colors(num_colors: int) -> List[str]:
        """Generate visually distinct colors using golden ratio."""
        colors = []
        golden_ratio = 0.618033988749895
        hue = random.random()  # Start with random hue
        
        for i in range(num_colors):
            hue += golden_ratio
            hue %= 1.0
            
            # Use varying saturation and lightness for more variety
            saturation = 0.6 + (i % 3) * 0.15  # 0.6, 0.75, 0.9
            lightness = 0.5 + (i % 2) * 0.1    # 0.5, 0.6
            
            # Convert HSL to RGB
            rgb = colorsys.hls_to_rgb(hue, lightness, saturation)
            hex_color = '#{:02x}{:02x}{:02x}'.format(
                int(rgb[0] * 255),
                int(rgb[1] * 255),
                int(rgb[2] * 255)
            )
            colors.append(hex_color)
        
        return colors


class PlagiarismMatch:
    """Represents a single plagiarism match with detailed metadata."""
    
    def __init__(self, target_sentence, target_idx, ref_sentence, ref_idx,
                 ref_name, similarity_score, match_type, method):
        self.target_sentence = target_sentence
        self.target_idx = target_idx
        self.ref_sentence = ref_sentence
        self.ref_idx = ref_idx
        self.ref_name = ref_name
        self.similarity_score = similarity_score
        self.match_type = match_type
        self.method = method
        
    def to_dict(self):
        return {
            'target_sentence': self.target_sentence,
            'target_idx': self.target_idx,
            'ref_sentence': self.ref_sentence,
            'ref_idx': self.ref_idx,
            'ref_name': self.ref_name,
            'similarity_score': self.similarity_score,
            'match_type': self.match_type,
            'method': self.method
        }


# ============================================================================
# TEXT EXTRACTION & PREPROCESSING
# ============================================================================


# ============================================================================
# NEW CLASS: CONTENT FILTER
# ============================================================================

class ContentFilter:
    """Filter out common institutional elements and metadata."""
    
    def __init__(self):
        # Regex patterns for metadata/institutional info
        self.ignore_patterns = [
            # Student information
            r'\b(?:student|id|identification|roll)\s*(?:no|number|#)?\s*:?\s*\d+',
            r'\b(?:student|candidate)\s+(?:name|id)\s*:',
            
            # Dates
            r'\b(?:submission|submitted|date)\s*:?\s*\d{1,2}[/-]\d{1,2}[/-]\d{2,4}',
            r'\b\d{1,2}[/-]\d{1,2}[/-]\d{2,4}\b',
            r'\b(?:january|february|march|april|may|june|july|august|september|october|november|december)\s+\d{1,2},?\s+\d{4}',
            
            # Contact information
            r'\bemail\s*:?\s*\S+@\S+\.\S+',
            r'\bphone\s*:?\s*[\d\s\-\(\)\+]+',
            r'\bmobile\s*:?\s*[\d\s\-\(\)\+]+',
            
            # Institutional
            r'\bdepartment\s+of\s+\w+',
            r'\buniversity\s+of\s+\w+',
            r'\bcollege\s+of\s+\w+',
            r'\bfaculty\s+of\s+\w+',
            r'\binstitute\s+of\s+\w+',
            
            # Course information
            r'\bcourse\s+(?:code|number|id)\s*:?\s*[A-Z]{2,4}\s*\d{3,4}',
            r'\bsemester\s*:?\s*\d+',
            r'\bsession\s*:?\s*\d{4}',
            
            # Advisor/Supervisor
            r'\b(?:advisor|supervisor|instructor|professor|dr\.)\s*:?\s*[A-Z]',
            r'\bsupervised\s+by\b',
            
            # Registration/Enrollment
            r'\bregistration\s+(?:number|no|#)\s*:?\s*\d+',
            r'\benrollment\s+(?:number|no|#)\s*:?\s*\d+',
        ]
        
        # Common phrases to ignore (case-insensitive)
        self.ignore_phrases = {
            'submitted by', 'submitted to', 'prepared by', 'prepared for',
            'course code', 'course name', 'course title',
            'instructor', 'professor', 'supervisor', 'advisor',
            'department', 'faculty', 'university', 'college', 'institute',
            'academic year', 'semester', 'session',
            'registration number', 'enrollment number', 'student id',
            'in partial fulfillment', 'partial fulfillment of',
            'requirement for the degree',
            'bachelor of', 'master of', 'doctor of',
            'approved by', 'examination committee'
        }
    
    def should_ignore_sentence(self, sentence: str) -> bool:
        """Check if sentence contains metadata/institutional boilerplate."""
        if not sentence or len(sentence.strip()) < 10:
            return True
        
        sentence_lower = sentence.lower()
        
        # Check ignore phrases
        for phrase in self.ignore_phrases:
            if phrase in sentence_lower:
                return True
        
        # Check regex patterns
        for pattern in self.ignore_patterns:
            if re.search(pattern, sentence_lower, re.IGNORECASE):
                return True
        
        # Ignore very short sentences (likely headers/metadata)
        word_count = len(sentence.split())
        if word_count < 5:
            # But check if it's likely a title/header
            if sentence.isupper() or sentence.istitle():
                return True
        
        return False


class PDFProcessor:
    """Handles PDF text extraction and preprocessing."""

    def __init__(self):
        self.content_filter = ContentFilter()  # NEW
    
    @staticmethod
    def extract_text_from_pdf(pdf_path: str) -> str:
        """Extract text from PDF with error handling."""
        text = ""
        try:
            with open(pdf_path, 'rb') as file:
                pdf_reader = PyPDF2.PdfReader(file)
                for page_num, page in enumerate(pdf_reader.pages):
                    try:
                        page_text = page.extract_text()
                        if page_text:
                            text += page_text + "\n"
                    except Exception as e:
                        print(f"  Warning: Error extracting page {page_num + 1}: {e}")
        except Exception as e:
            print(f" Error reading PDF {pdf_path}: {e}")
            raise
        return text
    
    @staticmethod
    def remove_references_section(text: str) -> str:
        """Remove references/bibliography section from text."""
        ref_headers = [
            r'\bReferences\b',
            r'\bBibliography\b',
            r'\bWorks Cited\b',
            r'\bLiterature Cited\b',
            r'\bCitations\b'
        ]
        
        earliest_pos = len(text)
        
        for header in ref_headers:
            match = re.search(header, text, re.IGNORECASE)
            if match:
                earliest_pos = min(earliest_pos, match.start())
        
        if earliest_pos < len(text):
            text = text[:earliest_pos]
            print(f"    Filtered out references section")
        
        return text
    
    def split_into_sentences(self, text: str, filter_metadata: bool = True) -> List[str]:  # ADDED PARAMETER
        """Split text into sentences using NLTK with optional metadata filtering."""
        text = re.sub(r'\s+', ' ', text)
        text = text.strip()
        
        sentences = sent_tokenize(text)
        
        filtered_sentences = []
        for sent in sentences:
            # NEW: Filter metadata/institutional boilerplate
            if filter_metadata and self.content_filter.should_ignore_sentence(sent):
                continue
            
            word_count = len(word_tokenize(sent))
            if word_count >= DetectionConfig.MIN_SENTENCE_LENGTH:
                filtered_sentences.append(sent.strip())
        
        return filtered_sentences
    
    @staticmethod
    def preprocess_text(text: str) -> str:
        """Normalize text for comparison."""
        text = text.lower()
        text = re.sub(r'\s+', ' ', text)
        text = re.sub(r'[^\w\s.,!?;:\-\']', '', text)
        return text.strip()


# ============================================================================
# N-GRAM FINGERPRINTING
# ============================================================================

class NGramFingerprinter:
    """Creates fingerprints using n-grams for efficient similarity detection."""
    
    def __init__(self, n=DetectionConfig.CHAR_NGRAM_SIZE, 
                 density=DetectionConfig.FINGERPRINT_DENSITY):
        self.n = n
        self.density = density
    
    def create_character_ngrams(self, text: str) -> List[str]:
        """Create overlapping character n-grams."""
        text = PDFProcessor.preprocess_text(text)
        text = text.replace(' ', '')
        
        if len(text) < self.n:
            return []
        
        ngrams_list = []
        for i in range(len(text) - self.n + 1):
            ngram = text[i:i + self.n]
            ngrams_list.append(ngram)
        
        return ngrams_list
    
    def create_word_ngrams(self, text: str, n=DetectionConfig.WORD_NGRAM_SIZE) -> List[str]:
        """Create overlapping word n-grams."""
        text = PDFProcessor.preprocess_text(text)
        words = word_tokenize(text)
        
        if len(words) < n:
            return []
        
        ngrams_list = []
        for i in range(len(words) - n + 1):
            ngram = ' '.join(words[i:i + n])
            ngrams_list.append(ngram)
        
        return ngrams_list
    
    def create_fingerprint(self, ngrams_list: List[str]) -> Set[str]:
        """Create document fingerprint using winnowing algorithm."""
        if not ngrams_list:
            return set()
        
        hashes = [hashlib.md5(ng.encode()).hexdigest() for ng in ngrams_list]
        
        fingerprints = set()
        window_size = self.density
        
        for i in range(0, len(hashes), window_size):
            window = hashes[i:i + window_size]
            if window:
                min_hash = min(window)
                fingerprints.add(min_hash)
        
        return fingerprints
    
    def jaccard_similarity(self, fp1: Set[str], fp2: Set[str]) -> float:
        """Calculate Jaccard similarity between two fingerprint sets."""
        if not fp1 or not fp2:
            return 0.0
        
        intersection = fp1.intersection(fp2)
        union = fp1.union(fp2)
        
        return len(intersection) / len(union) if union else 0.0


# ============================================================================
# SEMANTIC ANALYSIS WITH VECTOR DATABASE
# ============================================================================

class SemanticAnalyzer:
    """Semantic analysis using sentence transformers and ChromaDB."""
    
    def __init__(self, model_name='all-mpnet-base-v2'):
        """Initialize with GPU support if available."""
        if torch.cuda.is_available():
            device = 'cuda'
            print(f" GPU detected: {torch.cuda.get_device_name(0)}")
        else:
            device = 'cpu'
            print(" Using CPU (no GPU detected)")
        
        print(f" Loading semantic model: {model_name} on {device.upper()}...")
        self.model = SentenceTransformer(model_name, device=device)
        self.model.max_seq_length = 512
        
        self.batch_size = 64 if device == 'cuda' else 32
        print(f"  Batch size: {self.batch_size}")
        
        self.chroma_client = chromadb.PersistentClient(
            path="./chroma_db"  # Saves to disk
        )
        self.collection = None
        print(" Semantic analyzer initialized successfully!")
    
    def create_collection(self, collection_name="reference_docs"):
        """Create collection if it doesn't exist."""
        try:
            self.collection = self.chroma_client.get_collection(name=collection_name)
            print(f"  Using existing collection with cached documents")
        except:
            self.collection = self.chroma_client.create_collection(
                name=collection_name,
                metadata={"description": "Reference documents for plagiarism detection"}
            )
            print(f"  Created new collection")
    
    def add_reference_documents(self, ref_sentences: List[str], 
                               ref_name: str, ref_idx_offset: int = 0):
        """Add reference document sentences to vector database."""
        if not self.collection:
            self.create_collection()
        
        # Check if this reference document is already cached
        try:
            existing = self.collection.get(
                ids=[f"{ref_name}_0"],
                include=[]
            )
            if existing['ids']:
                print(f"   âœ“ {ref_name} already cached, skipping...")
                return
        except:
            pass
        
        print(f"   Encoding {len(ref_sentences)} sentences from {ref_name}...")
        
        embeddings = self.model.encode(
            ref_sentences, 
            show_progress_bar=True,
            batch_size=self.batch_size,
            convert_to_numpy=True
        )
        
        ids = [f"{ref_name}_{ref_idx_offset + i}" for i in range(len(ref_sentences))]
        metadatas = [
            {
                'ref_name': ref_name,
                'sentence_idx': ref_idx_offset + i,
                'sentence': ref_sentences[i]
            }
            for i in range(len(ref_sentences))
        ]
        
        batch_size = 1000
        for i in range(0, len(ref_sentences), batch_size):
            end_idx = min(i + batch_size, len(ref_sentences))
            self.collection.add(
                embeddings=embeddings[i:end_idx].tolist(),
                documents=ref_sentences[i:end_idx],
                metadatas=metadatas[i:end_idx],
                ids=ids[i:end_idx]
            )
        
        print(f"   Added {len(ref_sentences)} sentences to vector database")
    
    def find_similar_sentences(self, query_sentence: str, 
                              top_k: int = 5) -> List[Dict]:
        """Find most similar sentences from reference documents."""
        if not self.collection:
            return []
        
        query_embedding = self.model.encode([query_sentence])[0]
        
        results = self.collection.query(
            query_embeddings=[query_embedding.tolist()],
            n_results=top_k
        )
        
        matches = []
        if results['distances'] and results['distances'][0]:
            for i, (distance, metadata, document) in enumerate(zip(
                results['distances'][0],
                results['metadatas'][0],
                results['documents'][0]
            )):
                similarity = 1 - (distance / 2)
                
                matches.append({
                    'ref_name': metadata['ref_name'],
                    'sentence_idx': metadata['sentence_idx'],
                    'ref_sentence': document,
                    'similarity': similarity
                })
        
        return matches
    


# ============================================================================
# NEW CLASS: IMAGE COMPARATOR
# ============================================================================

class ImageComparator:
    """Compare images across documents using perceptual hashing."""

    def __init__(self, similarity_threshold=0.85):
        self.threshold = similarity_threshold
        self.hash_size = 16
        self.common_image_hashes = set()
        self.min_image_size = (50, 50)
    
    def extract_images_from_pdf(self, pdf_path: str) -> List[Dict]:
        """Extract all images from PDF with perceptual hashes."""
        doc = fitz.open(pdf_path)
        images = []
        
        print(f"      Extracting images from {os.path.basename(pdf_path)}...")
        
        for page_num in range(len(doc)):
            page = doc[page_num]
            image_list = page.get_images(full=True)
            
            for img_index, img in enumerate(image_list):
                try:
                    xref = img[0]
                    base_image = doc.extract_image(xref)
                    image_bytes = base_image["image"]
                    
                    # Convert to PIL Image
                    pil_image = Image.open(io.BytesIO(image_bytes))
                    
                    if pil_image.size[0] < self.min_image_size[0] or pil_image.size[1] < self.min_image_size[1]:
                        continue

                    phash = imagehash.phash(pil_image, hash_size=self.hash_size)

                    images.append({
                        'page': page_num + 1,
                        'index': img_index,
                        'xref': xref,
                        'hash': phash,
                        'size': pil_image.size,
                        'format': base_image.get("ext", "unknown"),
                        'image': pil_image,
                        'is_validated': pil_image.size[0] >= 100 and pil_image.size[1] >= 100
                    })
                except Exception as e:
                    print(f"        Warning: Could not process image on page {page_num + 1}: {e}")
        
        doc.close()
        print(f"      Found {len(images)} images")
        return images
    
    def compare_images(self, target_images: List[Dict],
                      ref_images: List[Dict],
                      ref_name: str) -> List[Dict]:
        """Find similar images between target and reference."""
        matches = []

        for t_img in target_images:
            for r_img in ref_images:
                hash_diff = t_img['hash'] - r_img['hash']

                max_diff = self.hash_size * self.hash_size
                similarity = 1 - (hash_diff / max_diff)

                if similarity >= self.threshold:
                    confidence = 'high' if similarity >= 0.90 else 'medium' if similarity >= 0.85 else 'low'

                    is_validated = (
                        t_img.get('is_validated', True) and
                        r_img.get('is_validated', True) and
                        similarity >= 0.90
                    )

                    matches.append({
                        'target_page': t_img['page'],
                        'ref_page': r_img['page'],
                        'ref_name': ref_name,
                        'similarity': similarity,
                        'hash_distance': hash_diff,
                        'target_size': t_img['size'],
                        'ref_size': r_img['size'],
                        'confidence': confidence,
                        'is_validated': is_validated
                    })

        return matches
    
    def find_common_images(self, all_ref_images: Dict[str, List[Dict]], 
                        occurrence_threshold: float = 0.9) -> Set:  # CHANGED from 0.7 to 0.9
        """
        Find images that appear in most reference documents (likely logos/common graphics).
        """
        if not all_ref_images or len(all_ref_images) < 3:  # NEW: Need at least 3 refs
            print(f"      Not enough references to determine common images")
            return set()
        
        num_refs = len(all_ref_images)
        min_occurrences = max(int(num_refs * occurrence_threshold), 2)  # CHANGED: At least 2 occurrences
        
        print(f"      Identifying common images (must appear in {min_occurrences}/{num_refs} references)...")
        
        # Count occurrences of each hash
        hash_counts = defaultdict(int)
        hash_to_refs = defaultdict(set)
        
        for ref_name, images in all_ref_images.items():
            seen_hashes = set()
            for img in images:
                img_hash = str(img['hash'])
                if img_hash not in seen_hashes:
                    hash_counts[img_hash] += 1
                    hash_to_refs[img_hash].add(ref_name)
                    seen_hashes.add(img_hash)
        
        # Find common hashes - only if they appear in MOST documents
        common_hashes = set()
        for img_hash, count in hash_counts.items():
            if count >= min_occurrences:
                common_hashes.add(img_hash)
                refs_with_image = hash_to_refs[img_hash]
                print(f"        Common image found in: {', '.join(list(refs_with_image)[:3])}{'...' if len(refs_with_image) > 3 else ''}")
        
        print(f"      Found {len(common_hashes)} common images to filter out")
        return common_hashes


# ============================================================================
# NEW CLASS: TABLE COMPARATOR
# ============================================================================

class TableComparator:
    """Extract and compare tables from PDFs using PyMuPDF."""

    def __init__(self, similarity_threshold=0.75, min_rows=3, min_cols=2, min_text_length=50):
        self.threshold = similarity_threshold
        self.min_rows = min_rows
        self.min_cols = min_cols
        self.min_text_length = min_text_length
    
    def extract_tables_from_pdf(self, pdf_path: str) -> List[Dict]:
        """Extract all tables using PyMuPDF with improved detection."""
        tables = []
        
        print(f"      Extracting tables from {os.path.basename(pdf_path)}...")
        
        try:
            doc = fitz.open(pdf_path)
            
            for page_num in range(len(doc)):
                page = doc[page_num]
                
                # Find tables using PyMuPDF's table detection
                table_finder = page.find_tables()
                tabs = table_finder.tables  # Get the actual list of tables
                
                print(f"        Page {page_num + 1}: Found {len(tabs)} potential tables")
                
                for table_idx, tab in enumerate(tabs):
                    try:
                        # Extract table as pandas DataFrame
                        df = tab.to_pandas()
                        
                        print(f"          Table {table_idx}: shape {df.shape}")

                        if df.empty or df.shape[0] < self.min_rows or df.shape[1] < self.min_cols:
                            print(f"          Skipping table (too small: {df.shape}, requires {self.min_rows}x{self.min_cols})")
                            continue

                        table_text = self._normalize_table_text(df)

                        if len(table_text.strip()) < self.min_text_length:
                            print(f"          Skipping table (text length {len(table_text)}, requires {self.min_text_length})")
                            continue
                        
                        tables.append({
                            'index': table_idx,
                            'page': page_num + 1,
                            'dataframe': df,
                            'text_content': table_text,
                            'shape': df.shape,
                            'bbox': tab.bbox  # Bounding box coordinates
                        })
                        
                        print(f"    Added table {table_idx} (shape: {df.shape})")
                        
                    except Exception as e:
                        print(f"          Warning: Could not process table {table_idx}: {e}")
            
            doc.close()
            print(f"      Successfully extracted {len(tables)} tables")
            
        except Exception as e:
            print(f"        ERROR extracting tables: {e}")
            import traceback
            traceback.print_exc()
        
        return tables
    
    def _normalize_table_text(self, df) -> str:
        """Normalize table to comparable text format."""
        # Remove whitespace, convert to lowercase
        text_rows = []
        for _, row in df.iterrows():
            row_text = ' '.join([str(cell).strip().lower() for cell in row if str(cell).strip()])
            if row_text:  # Skip empty rows
                text_rows.append(row_text)
        
        return '\n'.join(text_rows)
    
    def compare_tables(self, target_tables: List[Dict],
                      ref_tables: List[Dict],
                      ref_name: str) -> List[Dict]:
        """Compare table contents using text similarity."""
        matches = []

        for t_table in target_tables:
            for r_table in ref_tables:
                if len(t_table['text_content']) < self.min_text_length or len(r_table['text_content']) < self.min_text_length:
                    continue

                similarity = SequenceMatcher(
                    None,
                    t_table['text_content'],
                    r_table['text_content']
                ).ratio()

                shape_similarity = self._compare_shapes(
                    t_table['shape'], r_table['shape']
                )

                combined_similarity = 0.7 * similarity + 0.3 * shape_similarity

                if combined_similarity >= self.threshold:
                    confidence = 'high' if combined_similarity >= 0.85 else 'medium' if combined_similarity >= 0.75 else 'low'

                    is_validated = (
                        combined_similarity >= 0.80 and
                        shape_similarity >= 0.70 and
                        t_table['shape'][0] >= self.min_rows and
                        r_table['shape'][0] >= self.min_rows
                    )

                    matches.append({
                        'target_page': t_table['page'],
                        'ref_page': r_table['page'],
                        'ref_name': ref_name,
                        'similarity': combined_similarity,
                        'text_similarity': similarity,
                        'shape_similarity': shape_similarity,
                        'target_shape': t_table['shape'],
                        'ref_shape': r_table['shape'],
                        'confidence': confidence,
                        'is_validated': is_validated
                    })

        return matches
    
    def _compare_shapes(self, shape1: tuple, shape2: tuple) -> float:
        """Compare table shapes (rows, columns)."""
        if shape1 == shape2:
            return 1.0
        
        # Calculate similarity based on dimension differences
        row_diff = abs(shape1[0] - shape2[0])
        col_diff = abs(shape1[1] - shape2[1])
        
        max_rows = max(shape1[0], shape2[0])
        max_cols = max(shape1[1], shape2[1])
        
        row_similarity = 1 - (row_diff / max_rows) if max_rows > 0 else 0
        col_similarity = 1 - (col_diff / max_cols) if max_cols > 0 else 0
        
        return (row_similarity + col_similarity) / 2


# ============================================================================
# MAIN PLAGIARISM DETECTOR
# ============================================================================

class AdvancedPlagiarismDetector:
    """Multi-layered plagiarism detection system."""
    
    def __init__(self, config: DetectionConfig = DetectionConfig()):
        self.config = config
        self.pdf_processor = PDFProcessor()
        self.ngram_fingerprinter = NGramFingerprinter()
        self.semantic_analyzer = SemanticAnalyzer()
        self.image_comparator = ImageComparator()  # NEW
        self.table_comparator = TableComparator()  # NEW
        self.reference_data = {}
        self.reference_images = {}  # NEW
        self.reference_tables = {}  # NEW
        self.common_image_hashes = set()  # NEW
        
    def categorize_similarity(self, score: float, method: str) -> str:
        """Categorize similarity score into high/medium/low/minimal."""
        if method == 'lexical':
            if score >= self.config.LEXICAL_THRESHOLD_HIGH:
                return 'high'
            elif score >= self.config.LEXICAL_THRESHOLD_MEDIUM:
                return 'medium'
            elif score >= self.config.LEXICAL_THRESHOLD_LOW:
                return 'low'
        else:  # semantic
            if score >= self.config.SEMANTIC_THRESHOLD_HIGH:
                return 'high'
            elif score >= self.config.SEMANTIC_THRESHOLD_MEDIUM:
                return 'medium'
            elif score >= self.config.SEMANTIC_THRESHOLD_LOW:
                return 'low'

        return 'minimal'

    def _integrate_non_text_matches(self, all_matches: Dict, image_matches: List[Dict],
                                   table_matches: List[Dict], target_sentences: List[str]) -> Dict:
        """Integrate image and table matches into overall plagiarism scores."""
        if not image_matches and not table_matches:
            return all_matches

        updated_matches = defaultdict(list)

        for idx, matches in all_matches.items():
            updated_matches[idx] = matches.copy()

        high_confidence_ref_pairs = set()

        for img_match in image_matches:
            ref_name = img_match['ref_name']
            similarity = img_match['similarity']
            confidence = img_match.get('confidence', 'medium')

            if confidence == 'high' and similarity >= 0.90:
                high_confidence_ref_pairs.add(ref_name)

        for tbl_match in table_matches:
            ref_name = tbl_match['ref_name']
            similarity = tbl_match['similarity']
            confidence = tbl_match.get('confidence', 'medium')

            if confidence == 'high' and similarity >= 0.85:
                high_confidence_ref_pairs.add(ref_name)

        for sent_idx, matches in updated_matches.items():
            for match in matches:
                if match.ref_name in high_confidence_ref_pairs:
                    match.similarity_score = min(1.0, match.similarity_score * 1.15)
                    if match.match_type == 'low':
                        match.match_type = 'medium'
                    elif match.match_type == 'medium':
                        match.match_type = 'high'

        if image_matches:
            for img_match in image_matches:
                if img_match.get('confidence') == 'high' and img_match['similarity'] >= 0.90:
                    synthetic_idx = len(target_sentences)
                    synthetic_match = PlagiarismMatch(
                        "[Identical Image Found]", synthetic_idx,
                        f"[Image on Page {img_match['ref_page']}]", img_match['ref_page'],
                        img_match['ref_name'], img_match['similarity'],
                        'high', 'image_match'
                    )
                    updated_matches[synthetic_idx] = [synthetic_match]

        if table_matches:
            for tbl_match in table_matches:
                if tbl_match.get('confidence') == 'high' and tbl_match['similarity'] >= 0.85:
                    synthetic_idx = len(target_sentences) + 1000 + len(updated_matches)
                    synthetic_match = PlagiarismMatch(
                        "[Identical Table Found]", synthetic_idx,
                        f"[Table on Page {tbl_match['ref_page']}]", tbl_match['ref_page'],
                        tbl_match['ref_name'], tbl_match['similarity'],
                        'high', 'table_match'
                    )
                    updated_matches[synthetic_idx] = [synthetic_match]

        return dict(updated_matches)
    
    def load_reference_documents(self, reference_pdfs: List[str]):
        """Load and process all reference documents."""
        print("\n" + "=" * 70)
        print("LOADING REFERENCE DOCUMENTS")
        print("=" * 70)
        
        # Generate random distinct colors for all references
        random_colors = DetectionConfig.generate_distinct_colors(len(reference_pdfs))
        
        for idx, ref_pdf in enumerate(reference_pdfs):
            ref_name = os.path.basename(ref_pdf)
            ref_number = idx + 1
            print(f"\n[{idx + 1}/{len(reference_pdfs)}] Processing: {ref_name}")
            
            # TEXT EXTRACTION
            ref_text = self.pdf_processor.extract_text_from_pdf(ref_pdf)
            ref_text = self.pdf_processor.remove_references_section(ref_text)
            ref_sentences = self.pdf_processor.split_into_sentences(ref_text, filter_metadata=True)  # ADDED filter_metadata
            print(f"  Extracted {len(ref_sentences)} sentences")
            
            # N-GRAM FINGERPRINTS
            print("  Creating n-gram fingerprints...")
            sentence_fingerprints = []
            for sent in ref_sentences:
                char_ngrams = self.ngram_fingerprinter.create_character_ngrams(sent)
                word_ngrams = self.ngram_fingerprinter.create_word_ngrams(sent)
                char_fp = self.ngram_fingerprinter.create_fingerprint(char_ngrams)
                word_fp = set(word_ngrams)
                
                sentence_fingerprints.append({
                    'char_fp': char_fp,
                    'word_fp': word_fp
                })
            
            # NEW: IMAGE EXTRACTION
            print("  Extracting images...")
            ref_images = self.image_comparator.extract_images_from_pdf(ref_pdf)
            self.reference_images[ref_name] = ref_images
            
            # NEW: TABLE EXTRACTION
            print("  Extracting tables...")
            ref_tables = self.table_comparator.extract_tables_from_pdf(ref_pdf)
            self.reference_tables[ref_name] = ref_tables
            
            self.reference_data[ref_name] = {
                'sentences': ref_sentences,
                'fingerprints': sentence_fingerprints,
                'color': random_colors[idx],
                'pdf_path': ref_pdf,
                'number': ref_number
            }
            
            self.semantic_analyzer.add_reference_documents(
                ref_sentences, ref_name, 0
            )
        
        # NEW: Identify common images (logos, etc.) across all references
        print("\nIdentifying common images across references...")
        self.common_image_hashes = self.image_comparator.find_common_images(
            self.reference_images,
            occurrence_threshold=0.7  # Image must appear in 70% of references
        )
        
        print("\n" + "=" * 70)
        print("All reference documents loaded successfully!")
        print("=" * 70)
    
    def analyze_target_document(self, target_pdf: str) -> Dict:
        """Comprehensive analysis of target document."""
        print("\n" + "=" * 70)
        print("ANALYZING TARGET DOCUMENT")
        print("=" * 70)
        
        print(f"\nExtracting text from: {os.path.basename(target_pdf)}")
        target_text = self.pdf_processor.extract_text_from_pdf(target_pdf)
        target_text = self.pdf_processor.remove_references_section(target_text)
        target_sentences = self.pdf_processor.split_into_sentences(target_text, filter_metadata=True)  # ADDED filter_metadata
        print(f"Extracted {len(target_sentences)} sentences")
        
        all_matches = defaultdict(list)
        
        print("\nPerforming multi-layered plagiarism detection...")
        print("-" * 70)
        
        for target_idx, target_sent in enumerate(target_sentences):
            if (target_idx + 1) % 50 == 0:
                print(f"   Processed {target_idx + 1}/{len(target_sentences)} sentences...")
            
            target_char_ngrams = self.ngram_fingerprinter.create_character_ngrams(target_sent)
            target_word_ngrams = self.ngram_fingerprinter.create_word_ngrams(target_sent)
            target_char_fp = self.ngram_fingerprinter.create_fingerprint(target_char_ngrams)
            target_word_fp = set(target_word_ngrams)
            
            for ref_name, ref_data in self.reference_data.items():
                ref_sentences = ref_data['sentences']
                ref_fingerprints = ref_data['fingerprints']
                
                for ref_idx, ref_fp_data in enumerate(ref_fingerprints):
                    char_similarity = self.ngram_fingerprinter.jaccard_similarity(
                        target_char_fp, ref_fp_data['char_fp']
                    )
                    
                    word_similarity = self.ngram_fingerprinter.jaccard_similarity(
                        target_word_fp, ref_fp_data['word_fp']
                    )
                    
                    lexical_similarity = max(char_similarity, word_similarity)
                    
                    match_type = self.categorize_similarity(lexical_similarity, 'lexical')
                    if match_type != 'minimal':
                        match = PlagiarismMatch(
                            target_sent, target_idx,
                            ref_sentences[ref_idx], ref_idx,
                            ref_name, lexical_similarity,
                            match_type, 'lexical'
                        )
                        all_matches[target_idx].append(match)
            
            semantic_matches = self.semantic_analyzer.find_similar_sentences(
                target_sent, top_k=10
            )
            
            for sem_match in semantic_matches:
                if sem_match['ref_name'] not in self.reference_data:
                    continue
                similarity = sem_match['similarity']
                match_type = self.categorize_similarity(similarity, 'semantic')
                
                if match_type != 'minimal':
                    existing_match = None
                    for existing in all_matches[target_idx]:
                        if (existing.ref_name == sem_match['ref_name'] and 
                            existing.ref_idx == sem_match['sentence_idx']):
                            existing_match = existing
                            break
                    
                    if existing_match:
                        if similarity > existing_match.similarity_score:
                            existing_match.similarity_score = similarity
                            existing_match.match_type = match_type
                            existing_match.method = 'semantic'
                    else:
                        match = PlagiarismMatch(
                            target_sent, target_idx,
                            sem_match['ref_sentence'], sem_match['sentence_idx'],
                            sem_match['ref_name'], similarity,
                            match_type, 'semantic'
                        )
                        all_matches[target_idx].append(match)
        
        print(f"   Processed all {len(target_sentences)} sentences")
        print("-" * 70)
        
        # NEW: IMAGE ANALYSIS
        print("\nAnalyzing images...")
        print("-" * 70)
        target_images = self.image_comparator.extract_images_from_pdf(target_pdf)
        print(f"   Extracted {len(target_images)} images from target document")

        # DISABLE common image filtering for now - check ALL images
        # This ensures we don't accidentally filter out legitimate matches
        print(f"   Skipping common image filtering - analyzing all images")
        filtered_target_images = target_images  # Don't filter anything

        image_matches = []
        for ref_name, ref_images in self.reference_images.items():
            print(f"   Comparing against {ref_name}: {len(ref_images)} images")
            
            # Don't filter reference images either
            matches = self.image_comparator.compare_images(
                filtered_target_images, 
                ref_images,  # Use all reference images
                ref_name
            )
            
            if matches:
                print(f"    Found {len(matches)} matching images")
            
            image_matches.extend(matches)

        print(f"   Total: Found {len(image_matches)} similar images")
        
        # NEW: TABLE ANALYSIS
        print("\nAnalyzing tables...")
        print("-" * 70)
        target_tables = self.table_comparator.extract_tables_from_pdf(target_pdf)
        
        table_matches = []
        for ref_name, ref_tables in self.reference_tables.items():
            matches = self.table_comparator.compare_tables(
                target_tables,
                ref_tables,
                ref_name
            )
            table_matches.extend(matches)
        
        print(f"   Found {len(table_matches)} similar tables")
        print("-" * 70)

        print("\nIntegrating image and table matches into plagiarism scores...")
        all_matches = self._integrate_non_text_matches(
            all_matches, image_matches, table_matches, target_sentences
        )

        # SUMMARY
        total_matches = sum(len(matches) for matches in all_matches.values())
        unique_sentences_with_matches = len(all_matches)

        print(f"\nDetection complete!")
        print(f"  â€¢ Sentences with potential plagiarism: {unique_sentences_with_matches}")
        print(f"  â€¢ Total text matches found: {total_matches}")
        print(f"  â€¢ Image matches found: {len(image_matches)}")
        print(f"  â€¢ Table matches found: {len(table_matches)}")
        
        return {
            'target_text': target_text,
            'target_sentences': target_sentences,
            'matches': dict(all_matches),
            'reference_data': self.reference_data,
            'image_matches': image_matches,  # NEW
            'table_matches': table_matches,  # NEW
            'target_images': filtered_target_images,  # NEW
            'target_tables': target_tables  # NEW
        }
    



class PDFLayoutPreserver:
    """Preserves original PDF layout while adding transparent highlights."""
    
    def __init__(self):
        self.highlight_alpha = 0.3  # Transparency level
    
    def get_text_instances_with_bbox(self, pdf_path: str) -> Dict[int, List[Dict]]:
        """Extract all text instances with their bounding boxes per page."""
        doc = fitz.open(pdf_path)
        page_text_instances = {}
        
        for page_num in range(len(doc)):
            page = doc[page_num]
            text_instances = page.get_text("dict")
            
            page_text_instances[page_num] = []
            
            for block in text_instances["blocks"]:
                if "lines" in block:
                    for line in block["lines"]:
                        for span in line["spans"]:
                            page_text_instances[page_num].append({
                                'text': span['text'],
                                'bbox': span['bbox'],
                                'font': span['font'],
                                'size': span['size']
                            })
        
        doc.close()
        return page_text_instances
    
    def find_sentence_bbox(self, sentence: str, page_text_instances: List[Dict]) -> List[tuple]:
        """Find bounding boxes for a sentence across text instances."""
        sentence_clean = sentence.strip()
        bboxes = []
        
        sentence_words = sentence_clean.split()
        
        for i, instance in enumerate(page_text_instances):
            instance_text = instance['text'].strip()
            
            for word in sentence_words:
                if word.lower() in instance_text.lower():
                    bboxes.append(instance['bbox'])
                    break
        
        if len(bboxes) > 1:
            bboxes = self._merge_adjacent_boxes(bboxes)
        
        return bboxes
    
    def _merge_adjacent_boxes(self, bboxes: List[tuple], 
                             horizontal_threshold: float = 5.0,
                             vertical_threshold: float = 3.0) -> List[tuple]:
        """Merge bounding boxes that are close together."""
        if not bboxes:
            return []
        
        sorted_boxes = sorted(bboxes, key=lambda b: (b[1], b[0]))
        
        merged = []
        current_box = list(sorted_boxes[0])
        
        for box in sorted_boxes[1:]:
            if (abs(box[1] - current_box[1]) < vertical_threshold and
                box[0] - current_box[2] < horizontal_threshold):
                current_box[2] = max(current_box[2], box[2])
                current_box[3] = max(current_box[3], box[3])
            else:
                merged.append(tuple(current_box))
                current_box = list(box)
        
        merged.append(tuple(current_box))
        return merged
    
    def _prepare_highlight_data(self, matches_dict: Dict, target_sentences: List[str],
                               reference_data: Dict) -> Dict[int, Dict]:
        """Prepare highlighting data - ONE color per sentence based on highest similarity."""
        highlight_data = {}
        
        for sent_idx, matches in matches_dict.items():
            if not matches or sent_idx >= len(target_sentences):
                continue
            
            best_match = max(matches, key=lambda m: m.similarity_score)
            ref_color_hex = reference_data[best_match.ref_name]['color']
            ref_number = reference_data[best_match.ref_name]['number']
            
            highlight_data[sent_idx] = {
                'color': ref_color_hex,
                'similarity': best_match.similarity_score,
                'ref_name': best_match.ref_name,
                'ref_number': ref_number,
                'sentence': target_sentences[sent_idx]
            }
        
        return highlight_data
    
    def create_highlighted_pdf(self, input_pdf: str, output_pdf: str,
                      matches_dict: Dict, target_sentences: List[str],
                      reference_data: Dict) -> None:
        """Create PDF with clean highlights and superscript numbers."""
        doc = fitz.open(input_pdf)
        
        print("   Extracting text coordinates from original PDF...")
        page_text_instances = self.get_text_instances_with_bbox(input_pdf)
        
        print("   Mapping sentences to pages...")
        sentence_to_page = self._map_sentences_to_pages(
            target_sentences, page_text_instances
        )
        
        print("   Selecting best match for each sentence...")
        highlight_data = self._prepare_highlight_data(
            matches_dict, target_sentences, reference_data
        )
        
        print(f"\n   Total sentences to highlight: {len(highlight_data)}")
        
        print("\n   Applying highlights with reference numbers...")
        highlight_count = 0
        highlights_applied = set()
        
        for sent_idx, hl_info in sorted(highlight_data.items()):
            sentence = hl_info['sentence']
            page_num = sentence_to_page.get(sent_idx, 0)
            
            if page_num >= len(doc):
                continue
            
            sentence_key = (page_num, sentence[:50])
            if sentence_key in highlights_applied:
                continue
            
            page = doc[page_num]
            rgb = self._hex_to_rgb_normalized(hl_info['color'])
            ref_number = hl_info['ref_number']  # Get the reference number
            
            highlighted = False
            
            for chunk_size in [100, 75, 50, 30, 20]:
                search_text = sentence[:chunk_size].strip() if len(sentence) > chunk_size else sentence.strip()
                
                if not search_text or len(search_text) < 10:
                    continue
                
                text_instances = page.search_for(search_text)
                
                if text_instances:
                    # Apply highlight
                    highlight = page.add_highlight_annot(text_instances[0])
                    highlight.set_colors(stroke=rgb)
                    
                    if hl_info['similarity'] >= 0.85:
                        highlight.set_opacity(0.4)
                    elif hl_info['similarity'] >= 0.70:
                        highlight.set_opacity(0.3)
                    else:
                        highlight.set_opacity(0.2)
                    
                    highlight.update()
                    
                    # ADD SUPERSCRIPT NUMBER at the end of the highlight
                    bbox = text_instances[0]
                    
                    # Position for superscript (top-right corner of highlight)
                    superscript_x = bbox.x1 + 2  # 2 points after text
                    superscript_y = bbox.y0 - 2  # 2 points above baseline
                    
                    # Insert superscript number
                    page.insert_text(
                        (superscript_x, superscript_y),
                        str(ref_number),
                        fontsize=6,  # Small font
                        color=(0, 0, 0),  # Black text
                        fontname="helv"
                    )
                    
                    highlight_count += 1
                    highlighted = True
                    highlights_applied.add(sentence_key)
                    break
            
            if highlight_count % 50 == 0 and highlight_count > 0:
                print(f"     Processed {highlight_count} highlights...")
        
        print(f"   Applied {highlight_count} highlights with reference numbers")
        doc.save(output_pdf, garbage=4, deflate=True)
        doc.close()
    
    # â† THESE METHODS SHOULD BE AT THIS INDENTATION LEVEL (same as create_highlighted_pdf)
    def _map_sentences_to_pages(self, sentences: List[str], 
                            page_text_instances: Dict) -> Dict[int, int]:
        """Map sentence indices to page numbers with improved accuracy."""
        sentence_to_page = {}
        
        page_texts = {}
        for page_num, instances in page_text_instances.items():
            page_text = ' '.join([inst['text'] for inst in instances])
            page_text = re.sub(r'\s+', ' ', page_text).strip()
            page_texts[page_num] = page_text.lower()
        
        for sent_idx, sentence in enumerate(sentences):
            sentence_clean = re.sub(r'\s+', ' ', sentence).strip().lower()
            
            best_page = 0
            best_score = 0
            
            sentence_start = sentence_clean[:50]
            
            for page_num, page_text in page_texts.items():
                if sentence_start in page_text:
                    sentence_to_page[sent_idx] = page_num
                    break
            else:
                sentence_start = sentence_clean[:30]
                for page_num, page_text in page_texts.items():
                    if sentence_start in page_text:
                        sentence_to_page[sent_idx] = page_num
                        break
                else:
                    for page_num, page_text in page_texts.items():
                        test_str = sentence_clean[:100]
                        score = SequenceMatcher(None, test_str, page_text).ratio()
                        if score > best_score:
                            best_score = score
                            best_page = page_num
                    
                    sentence_to_page[sent_idx] = best_page
        
        return sentence_to_page
    
    def _hex_to_rgb_normalized(self, hex_color: str) -> tuple:
        """Convert hex color to normalized RGB tuple for fitz."""
        hex_color = hex_color.lstrip('#')
        r, g, b = int(hex_color[0:2], 16), int(hex_color[2:4], 16), int(hex_color[4:6], 16)
        return (r/255.0, g/255.0, b/255.0)


# ============================================================================
# TURNITIN-STYLE PDF REPORT
# ============================================================================

class TurnitinStyleReport:
    """Generate Turnitin-style plagiarism report with preserved layout."""
    def __init__(self):
            self.page_width, self.page_height = letter
            self.margin = 0.75 * inch
            self.text_width = self.page_width - 2 * self.margin
            self.layout_preserver = PDFLayoutPreserver()
        
    def create_report(self, analysis_result: Dict, output_path: str, 
                    original_pdf_path: str):
            """Create Turnitin-style PDF report preserving original layout."""
            
            target_sentences = analysis_result['target_sentences']
            matches_dict = analysis_result['matches']
            reference_data = analysis_result['reference_data']
            image_matches = analysis_result.get('image_matches', [])
            table_matches = analysis_result.get('table_matches', [])
            
            # Calculate similarity (your existing logic)
            total_sentences = len(target_sentences)
            sentences_flagged = len([idx for idx in matches_dict.keys() if idx < total_sentences])
            
            all_image_matches = len(image_matches)
            all_table_matches = len(table_matches)
            
            total_target_images = len(analysis_result.get('target_images', []))
            total_target_tables = len(analysis_result.get('target_tables', []))
            
            total_items = total_sentences + total_target_images + total_target_tables
            matched_items = sentences_flagged + all_image_matches + all_table_matches
            
            if total_items > 0:
                similarity_percentage = (matched_items / total_items) * 100
            else:
                similarity_percentage = 0
            
            print(f"\n   SIMILARITY CALCULATION:")
            print(f"   Matched items: {matched_items}/{total_items} = {similarity_percentage:.1f}%")
            
            # Create summary page
            summary_pdf = output_path.replace('.pdf', '_summary.pdf')
            self._create_summary_page(summary_pdf, similarity_percentage, 
                                    sentences_flagged, total_sentences, reference_data)
            
            # Create highlighted version
            highlighted_pdf = output_path.replace('.pdf', '_highlighted.pdf')
            print("   Adding highlights to original document...")
            self.layout_preserver.create_highlighted_pdf(
                original_pdf_path, highlighted_pdf,
                matches_dict, target_sentences, reference_data
            )
            
            # âœ… NEW: Create image comparison page if there are image matches
            image_pdf = None
            if image_matches:
                print("   Creating image comparison page...")
                image_pdf = self._create_image_comparison_page(
                    image_matches,
                    analysis_result.get('target_images', []),
                    analysis_result.get('reference_images', {})
                )
            
            # Merge all PDFs
            print("   Merging pages...")
            if image_pdf:
                self._merge_pdfs_with_images(summary_pdf, highlighted_pdf, image_pdf, output_path)
                # Clean up
                import os
                if os.path.exists(image_pdf):
                    os.remove(image_pdf)
            else:
                self._merge_pdfs(summary_pdf, highlighted_pdf, output_path)
            
            # Clean up temp files
            import os
            if os.path.exists(summary_pdf):
                os.remove(summary_pdf)
            if os.path.exists(highlighted_pdf):
                os.remove(highlighted_pdf)
        
    def _create_summary_page(self, output_path: str, similarity_percentage: float,
                                sentences_flagged: int, total_sentences: int,
                                reference_data: Dict):
            """Create the summary/cover page."""
            c = canvas.Canvas(output_path, pagesize=letter)
            
            # Header with similarity score
            self._create_header(c, similarity_percentage, sentences_flagged, total_sentences)
            
            # Color legend
            self._create_color_legend(c, reference_data)
            
            c.save()
        
    def _create_header(self, c: canvas.Canvas, similarity_percentage: float, 
                        sentences_flagged: int, total_sentences: int):
            """Create Turnitin-style header with similarity score."""
            y = self.page_height - 0.5 * inch
            
            # Determine box color based on similarity
            if similarity_percentage >= 75:
                box_color = HexColor('#FF4444')
            elif similarity_percentage >= 50:
                box_color = HexColor('#FFA500')
            elif similarity_percentage >= 25:
                box_color = HexColor('#FFD700')
            else:
                box_color = HexColor('#4CAF50')
            
            # Draw similarity percentage box
            c.setFillColor(box_color)
            c.rect(self.margin, y - 60, 80, 60, fill=1)
            
            c.setFillColorRGB(1, 1, 1)
            c.setFont("Helvetica-Bold", 28)
            c.drawCentredString(self.margin + 40, y - 35, f"{similarity_percentage:.0f}%")
            
            c.setFont("Helvetica", 9)
            c.drawCentredString(self.margin + 40, y - 50, "SIMILARITY")
            
            # Report title and stats
            c.setFillColorRGB(0, 0, 0)
            c.setFont("Helvetica-Bold", 14)
            c.drawString(self.margin + 100, y - 20, "Plagiarism Detection Report")
            
            c.setFont("Helvetica", 10)
            c.drawString(self.margin + 100, y - 38, f"Sentences analyzed: {total_sentences}")
            c.drawString(self.margin + 100, y - 52, f"Matches found: {sentences_flagged}")
            
            # Separator line
            c.setStrokeColorRGB(0.7, 0.7, 0.7)
            c.setLineWidth(0.5)
            c.line(self.margin, y - 70, self.page_width - self.margin, y - 70)

    def _apply_highlight_with_intensity(self, page, rect, base_rgb, similarity):
        """Apply highlight with opacity based on similarity score."""
        # Higher similarity = darker highlight
        if similarity >= 0.85:
            alpha = 0.4  # High similarity - more opaque
        elif similarity >= 0.70:
            alpha = 0.3  # Medium similarity
        else:
            alpha = 0.2  # Low similarity - lighter
        
        highlight = page.add_highlight_annot(rect)
        highlight.set_colors(stroke=base_rgb)
        highlight.set_opacity(alpha)
        highlight.update()
        
        return highlight
    
    def _create_color_legend(self, c: canvas.Canvas, reference_data: Dict):
        """Create color legend with reference numbers."""
        y = self.page_height - 1.7 * inch
        
        c.setFont("Helvetica-Bold", 11)
        c.drawString(self.margin, y, "Source Color Legend:")
        y -= 15
        
        c.setFont("Helvetica", 8)
        c.setFillColorRGB(0.3, 0.3, 0.3)
        c.drawString(self.margin, y, 
                    "When text matches multiple sources, only the highest similarity source is highlighted")
        y -= 20
        
        c.setFont("Helvetica", 9)
        c.setFillColorRGB(0, 0, 0)
        
        # Sort by number to show in order
        sorted_refs = sorted(reference_data.items(), 
                            key=lambda x: x[1]['number'])
        
        num_refs = len(sorted_refs)
        refs_per_column = (num_refs + 1) // 2
        
        col1_x = self.margin + 10
        col2_x = self.page_width / 2 + 20
        current_col = 1
        col_y = y
        
        for idx, (ref_name, ref_info) in enumerate(sorted_refs):
            # Get display color (same logic as before)
            base_color = ref_info['color'].lstrip('#')
            r, g, b = int(base_color[0:2], 16), int(base_color[2:4], 16), int(base_color[4:6], 16)
            pdf_r, pdf_g, pdf_b = r / 255.0, g / 255.0, b / 255.0
            alpha = 0.3
            final_r = pdf_r * alpha + 1.0 * (1 - alpha)
            final_g = pdf_g * alpha + 1.0 * (1 - alpha)
            final_b = pdf_b * alpha + 1.0 * (1 - alpha)
            legend_hex = f'#{int(final_r*255):02X}{int(final_g*255):02X}{int(final_b*255):02X}'
            
            # Determine column position
            if current_col == 1:
                x = col1_x
            else:
                x = col2_x
            
            # Draw color box
            c.setFillColor(HexColor(legend_hex))
            c.rect(x, col_y - 8, 20, 12, fill=1)
            
            # Draw number and text
            c.setFillColorRGB(0, 0, 0)
            ref_number = ref_info['number']
            # ADD NUMBER in format: "[1] filename.pdf"
            c.drawString(x + 25, col_y, f"[{ref_number}] {ref_name}")
            
            col_y -= 18
            
            # Switch to second column
            if idx + 1 == refs_per_column and current_col == 1:
                current_col = 2
                col_y = y
        
        # Separator line
        separator_y = self.page_height - 1.7 * inch - 25 - (refs_per_column * 18) - 10
        c.setStrokeColorRGB(0.7, 0.7, 0.7)
        c.setLineWidth(0.5)
        c.line(self.margin, separator_y, self.page_width - self.margin, separator_y)
    
    def _merge_pdfs(self, summary_pdf: str, highlighted_pdf: str, output_pdf: str):
        """Merge summary page with highlighted document."""
        summary_doc = fitz.open(summary_pdf)
        highlighted_doc = fitz.open(highlighted_pdf)
        
        # Create output document
        output_doc = fitz.open()
        
        # Add summary page
        output_doc.insert_pdf(summary_doc)
        
        # Add all pages from highlighted document
        output_doc.insert_pdf(highlighted_doc)
        
        # Save merged document
        output_doc.save(output_pdf)
        
        summary_doc.close()
        highlighted_doc.close()
        output_doc.close()

    def _create_image_comparison_page(self, image_matches: List[Dict],
                                  target_images: List[Dict], 
                                  reference_images: Dict) -> str:
        """Create a separate PDF page showing copied images side-by-side."""
        if not image_matches:
            return None
        
        # Filter for high confidence only (90%+)
        high_conf = [m for m in image_matches if m.get('similarity', 0) >= 0.90]
        
        if not high_conf:
            return None
        
        import tempfile
        import os
        
        # Create temp file for image page
        temp_pdf = os.path.join(tempfile.gettempdir(), "image_comparison_page.pdf")
        
        doc = fitz.open()
        page = doc.new_page(width=612, height=792)  # Letter size
        
        y_pos = 50
        
        # Title
        page.insert_text((50, y_pos), "Copied Images Detected", 
                        fontsize=16, fontname="helv", color=(0, 0, 0))
        y_pos += 25
        
        page.insert_text((50, y_pos), 
                        f"Found {len(high_conf)} identical or near-identical images (â‰¥90% similarity)",
                        fontsize=9, fontname="helv", color=(0, 0, 0))
        y_pos += 35
        
        # Process each match
        for idx, match in enumerate(high_conf[:6]):  # Max 6 images per page
            if y_pos > 680:  # Need new page
                page = doc.new_page(width=612, height=792)
                y_pos = 50
            
            # Match header
            page.insert_text((50, y_pos), 
                            f"Match #{idx + 1}: {match['ref_name']}", 
                            fontsize=10, fontname="helv", color=(0, 0, 0))
            y_pos += 15
            
            page.insert_text((50, y_pos), 
                            f"Similarity: {match['similarity']:.1%}  |  "
                            f"Your Page: {match['target_page']}  |  "
                            f"Reference Page: {match['ref_page']}",
                            fontsize=8, fontname="helv", color=(0.3, 0.3, 0.3))
            y_pos += 20
            
            # Find images
            target_img = None
            ref_img = None
            
            for t_img in target_images:
                if t_img['page'] == match['target_page']:
                    target_img = t_img
                    break
            
            for r_img in reference_images.get(match['ref_name'], []):
                if r_img['page'] == match['ref_page']:
                    ref_img = r_img
                    break
            
            if target_img and ref_img:
                try:
                    import io
                    from PIL import Image
                    
                    # Get PIL images
                    t_pil = target_img['image']
                    r_pil = ref_img['image']
                    
                    # Convert to RGB
                    if t_pil.mode != 'RGB':
                        t_pil = t_pil.convert('RGB')
                    if r_pil.mode != 'RGB':
                        r_pil = r_pil.convert('RGB')
                    
                    # Resize to max 180x180
                    max_size = (180, 180)
                    t_pil.thumbnail(max_size, Image.Resampling.LANCZOS)
                    r_pil.thumbnail(max_size, Image.Resampling.LANCZOS)
                    
                    # Convert to bytes
                    t_bytes = io.BytesIO()
                    r_bytes = io.BytesIO()
                    t_pil.save(t_bytes, format='PNG')
                    r_pil.save(r_bytes, format='PNG')
                    
                    # Labels
                    page.insert_text((80, y_pos), "YOUR IMAGE", 
                                fontsize=7, fontname="helv", color=(0, 0, 0))
                    page.insert_text((340, y_pos), "REFERENCE IMAGE", 
                                fontsize=7, fontname="helv", color=(0, 0, 0))
                    y_pos += 10
                    
                    # Draw border boxes
                    t_w, t_h = t_pil.size
                    r_w, r_h = r_pil.size
                    
                    # Insert images
                    t_rect = fitz.Rect(70, y_pos, 70 + t_w, y_pos + t_h)
                    r_rect = fitz.Rect(330, y_pos, 330 + r_w, y_pos + r_h)
                    
                    page.insert_image(t_rect, stream=t_bytes.getvalue())
                    page.insert_image(r_rect, stream=r_bytes.getvalue())
                    
                    # Draw border around images
                    page.draw_rect(fitz.Rect(68, y_pos - 2, 72 + t_w, y_pos + t_h + 2),
                                color=(0.7, 0.7, 0.7), width=0.5)
                    page.draw_rect(fitz.Rect(328, y_pos - 2, 332 + r_w, y_pos + r_h + 2),
                                color=(0.7, 0.7, 0.7), width=0.5)
                    
                    y_pos += max(t_h, r_h) + 10
                    
                    # Warning text
                    if match['similarity'] >= 0.95:
                        warning = "âš  These images appear identical"
                    else:
                        warning = "âš  These images are very similar"
                    
                    page.insert_text((50, y_pos), warning,
                                fontsize=7, fontname="helv-oblique", 
                                color=(0.6, 0, 0))
                    y_pos += 20
                    
                except Exception as e:
                    page.insert_text((50, y_pos), 
                                f"Error displaying images: {str(e)[:60]}",
                                fontsize=7, fontname="helv", color=(0.5, 0, 0))
                    y_pos += 15
            else:
                page.insert_text((50, y_pos), "Images not available for display",
                                fontsize=7, fontname="helv")
                y_pos += 15
            
            # Separator
            page.draw_line((50, y_pos), (550, y_pos), color=(0.85, 0.85, 0.85), width=0.5)
            y_pos += 20
        
        # Save
        doc.save(temp_pdf)
        doc.close()
        
        return temp_pdf
    
    def _merge_pdfs_with_images(self, summary_pdf: str, highlighted_pdf: str, 
                            image_pdf: str, output_pdf: str):
        """Merge summary + images + highlighted document."""
        summary_doc = fitz.open(summary_pdf)
        highlighted_doc = fitz.open(highlighted_pdf)
        image_doc = fitz.open(image_pdf)
        
        output_doc = fitz.open()
        
        # Add summary page
        output_doc.insert_pdf(summary_doc)
        
        # âœ… Add image comparison page RIGHT AFTER summary
        output_doc.insert_pdf(image_doc)
        
        # Add all highlighted pages
        output_doc.insert_pdf(highlighted_doc)
        
        # Save
        output_doc.save(output_pdf)
        
        summary_doc.close()
        highlighted_doc.close()
        image_doc.close()
        output_doc.close()


# ============================================================================
# DETAILED PDF REPORT
# ============================================================================

class DetailedPDFReport:
    """Generate comprehensive PDF report with multi-occurrence highlighting."""
    
    def __init__(self):
        self.page_width, self.page_height = letter
        self.margin = 0.75 * inch
        self.text_width = self.page_width - 2 * self.margin
    
    def create_report(self, analysis_result: Dict, output_path: str):
        """Create detailed PDF report with color-coded highlights."""
        c = canvas.Canvas(output_path, pagesize=letter)
        
        target_sentences = analysis_result['target_sentences']
        matches_dict = analysis_result['matches']
        reference_data = analysis_result['reference_data']
        
        self._create_title_page(c, analysis_result)
        
        c.showPage()
        self._create_legend_page(c, reference_data)
        
        c.showPage()
        self._create_highlighted_document(c, target_sentences, matches_dict, reference_data)
        
        c.showPage()
        self._create_summary_page(c, analysis_result)

        # NEW: Add image and table matches
        if 'image_matches' in analysis_result and analysis_result['image_matches']:
            self._create_image_matches_page(c, analysis_result['image_matches'])
        
        if 'table_matches' in analysis_result and analysis_result['table_matches']:
            self._create_table_matches_page(c, analysis_result['table_matches'])
        
        c.save()
        print(f"\n{'=' * 70}")
        print(f" Detailed report saved to: {output_path}")
        print(f"{'=' * 70}")
    
    def _create_title_page(self, c: canvas.Canvas, analysis_result: Dict):
        """Create title page."""
        y = self.page_height - 2 * inch
        
        c.setFont("Helvetica-Bold", 24)
        c.drawCentredString(self.page_width / 2, y, "Plagiarism Detection Report")
        y -= 60
        
        c.setFont("Helvetica", 12)
        c.drawCentredString(self.page_width / 2, y, 
                           "Advanced Multi-Layer Analysis")
        y -= 40
        
        matches_dict = analysis_result['matches']
        total_sentences = len(analysis_result['target_sentences'])
        sentences_with_matches = len(matches_dict)
        
        c.setFont("Helvetica-Bold", 14)
        c.drawString(self.margin, y, "Analysis Summary:")
        y -= 30
        
        c.setFont("Helvetica", 12)
        c.drawString(self.margin + 20, y, f"Total sentences: {total_sentences}")
        y -= 20
        c.drawString(self.margin + 20, y, f"Sentences flagged: {sentences_with_matches}")
        y -= 20
        
        if total_sentences > 0:
            percentage = (sentences_with_matches / total_sentences) * 100
            c.drawString(self.margin + 20, y, f"Similarity percentage: {percentage:.1f}%")
    
    def _create_legend_page(self, c: canvas.Canvas, reference_data: Dict):
        """Create legend showing color codes."""
        y = self.page_height - self.margin
        
        c.setFont("Helvetica-Bold", 16)
        c.drawString(self.margin, y, "Color Legend")
        y -= 40
        
        c.setFont("Helvetica-Bold", 12)
        c.drawString(self.margin, y, "Reference Documents:")
        y -= 25
        
        c.setFont("Helvetica", 10)
        for ref_name, ref_info in reference_data.items():
            color = HexColor(ref_info['color'])
            c.setFillColor(color)
            c.rect(self.margin + 10, y - 10, 20, 15, fill=1)
            c.setFillColorRGB(0, 0, 0)
            c.drawString(self.margin + 40, y, f"{ref_name}")
            y -= 25
        
        y -= 20
        c.setFont("Helvetica-Bold", 12)
        c.drawString(self.margin, y, "Match Severity:")
        y -= 25
        
        c.setFont("Helvetica", 10)
        severity_colors = [
            ("High (75-100%)", DetectionConfig.COLORS['high']),
            ("Medium (50-74%)", DetectionConfig.COLORS['medium']),
            ("Low (25-49%)", DetectionConfig.COLORS['low'])
        ]
        
        for label, color_hex in severity_colors:
            color = HexColor(color_hex)
            c.setFillColor(color)
            c.rect(self.margin + 10, y - 10, 20, 15, fill=1)
            c.setFillColorRGB(0, 0, 0)
            c.drawString(self.margin + 40, y, label)
            y -= 25
    
    def _create_highlighted_document(self, c: canvas.Canvas, target_sentences: List[str],
                                    matches_dict: Dict, reference_data: Dict):
        """Create highlighted document with all occurrences noted."""
        y = self.page_height - self.margin
        
        c.setFont("Helvetica-Bold", 14)
        c.drawString(self.margin, y, "Highlighted Document")
        y -= 30
        
        c.setFont("Helvetica", 9)
        line_height = 12
        
        for idx, sentence in enumerate(target_sentences):
            if y < self.margin + 100:
                c.showPage()
                y = self.page_height - self.margin
                c.setFont("Helvetica", 9)
            
            words = sentence.split()
            lines = []
            current_line = []
            
            for word in words:
                current_line.append(word)
                line_text = ' '.join(current_line)
                if c.stringWidth(line_text, "Helvetica", 9) > self.text_width - 20:
                    current_line.pop()
                    if current_line:
                        lines.append(' '.join(current_line))
                    current_line = [word]
            
            if current_line:
                lines.append(' '.join(current_line))
            
            if idx in matches_dict:
                matches = matches_dict[idx]
                primary_match = matches[0]
                ref_color = reference_data[primary_match.ref_name]['color']
                
                for line in lines:
                    text_width = c.stringWidth(line, "Helvetica", 9)
                    c.setFillColor(HexColor(ref_color))
                    c.rect(self.margin - 2, y - 2, text_width + 4, line_height, fill=1)
                    c.setFillColorRGB(0, 0, 0)
                    c.drawString(self.margin, y, line)
                    y -= line_height
                
                c.setFont("Helvetica-Oblique", 7)
                for match_idx, match in enumerate(matches):
                    details = (f"  [{match_idx + 1}] {match.ref_name}: "
                             f"{match.similarity_score:.1%} similarity "
                             f"({match.match_type}, {match.method})")
                    c.drawString(self.margin + 15, y, details)
                    y -= 10
                
                c.setFont("Helvetica", 9)
                y -= 8
            else:
                for line in lines:
                    c.drawString(self.margin, y, line)
                    y -= line_height
                y -= 5
    
    def _create_summary_page(self, c: canvas.Canvas, analysis_result: Dict):
        """Create detailed summary statistics."""
        y = self.page_height - self.margin
        
        c.setFont("Helvetica-Bold", 16)
        c.drawString(self.margin, y, "Detailed Analysis Summary")
        y -= 40
        
        matches_dict = analysis_result['matches']
        reference_data = analysis_result['reference_data']
        total_sentences = len(analysis_result['target_sentences'])
        
        c.setFont("Helvetica-Bold", 12)
        c.drawString(self.margin, y, "Overall Statistics:")
        y -= 25
        
        c.setFont("Helvetica", 10)
        sentences_flagged = len(matches_dict)
        total_matches = sum(len(matches) for matches in matches_dict.values())
        
        c.drawString(self.margin + 10, y, f"Total sentences analyzed: {total_sentences}")
        y -= 18
        c.drawString(self.margin + 10, y, f"Sentences flagged for plagiarism: {sentences_flagged}")
        y -= 18
        c.drawString(self.margin + 10, y, f"Total similarity matches found: {total_matches}")
        y -= 18
        
        if total_sentences > 0:
            percentage = (sentences_flagged / total_sentences) * 100
            c.drawString(self.margin + 10, y, f"Overall similarity rate: {percentage:.2f}%")
        y -= 30
        
        c.setFont("Helvetica-Bold", 12)
        c.drawString(self.margin, y, "Matches by Severity:")
        y -= 25
        
        severity_counts = {'high': 0, 'medium': 0, 'low': 0}
        for matches in matches_dict.values():
            for match in matches:
                severity_counts[match.match_type] += 1
        
        c.setFont("Helvetica", 10)
        c.drawString(self.margin + 10, y, f"High severity (75-100%): {severity_counts['high']}")
        y -= 18
        c.drawString(self.margin + 10, y, f"Medium severity (50-74%): {severity_counts['medium']}")
        y -= 18
        c.drawString(self.margin + 10, y, f"Low severity (25-49%): {severity_counts['low']}")
        y -= 30
        
        c.setFont("Helvetica-Bold", 12)
        c.drawString(self.margin, y, "Detection Method Breakdown:")
        y -= 25

        method_counts = {'lexical': 0, 'semantic': 0, 'image_match': 0, 'table_match': 0}
        for matches in matches_dict.values():
            for match in matches:
                if match.method in method_counts:
                    method_counts[match.method] += 1

        c.setFont("Helvetica", 10)
        c.drawString(self.margin + 10, y, f"Lexical matches (n-gram): {method_counts['lexical']}")
        y -= 18
        c.drawString(self.margin + 10, y, f"Semantic matches (meaning): {method_counts['semantic']}")
        y -= 18
        c.drawString(self.margin + 10, y, f"Image matches: {method_counts['image_match']}")
        y -= 18
        c.drawString(self.margin + 10, y, f"Table matches: {method_counts['table_match']}")
        y -= 30
        
        c.setFont("Helvetica-Bold", 12)
        c.drawString(self.margin, y, "Matches by Reference Document:")
        y -= 25
        
        ref_match_counts = defaultdict(int)
        for matches in matches_dict.values():
            for match in matches:
                ref_match_counts[match.ref_name] += 1
        
        c.setFont("Helvetica", 10)
        for ref_name, count in sorted(ref_match_counts.items(), key=lambda x: x[1], reverse=True):
            if y < self.margin + 50:
                c.showPage()
                y = self.page_height - self.margin
                c.setFont("Helvetica", 10)
            
            color = HexColor(reference_data[ref_name]['color'])
            c.setFillColor(color)
            c.rect(self.margin + 10, y - 8, 15, 12, fill=1)
            c.setFillColorRGB(0, 0, 0)
            c.drawString(self.margin + 30, y, f"{ref_name}: {count} matches")
            y -= 18

    def _create_image_matches_page(self, c: canvas.Canvas, image_matches: List[Dict]):
        """Create page showing image similarity matches."""
        if not image_matches:
            return
        
        c.showPage()
        y = self.page_height - self.margin
        
        c.setFont("Helvetica-Bold", 16)
        c.drawString(self.margin, y, "Image Similarity Matches")
        y -= 40
        
        c.setFont("Helvetica", 10)
        for idx, match in enumerate(image_matches[:20]):  # Limit to top 20
            if y < self.margin + 100:
                c.showPage()
                y = self.page_height - self.margin
            
            c.drawString(self.margin, y, 
                        f"Match {idx + 1}: {match['ref_name']}")
            y -= 15
            c.drawString(self.margin + 20, y,
                        f"Target page {match['target_page']} â†” Reference page {match['ref_page']}")
            y -= 15
            c.drawString(self.margin + 20, y,
                        f"Similarity: {match['similarity']:.1%}")
            y -= 25
    
    def _create_table_matches_page(self, c: canvas.Canvas, table_matches: List[Dict]):
        """Create page showing table similarity matches."""
        if not table_matches:
            return
        
        c.showPage()
        y = self.page_height - self.margin
        
        c.setFont("Helvetica-Bold", 16)
        c.drawString(self.margin, y, "Table Similarity Matches")
        y -= 40
        
        c.setFont("Helvetica", 10)
        for idx, match in enumerate(table_matches[:20]):  # Limit to top 20
            if y < self.margin + 100:
                c.showPage()
                y = self.page_height - self.margin
            
            c.drawString(self.margin, y,
                        f"Match {idx + 1}: {match['ref_name']}")
            y -= 15
            c.drawString(self.margin + 20, y,
                        f"Target page {match['target_page']} â†” Reference page {match['ref_page']}")
            y -= 15
            c.drawString(self.margin + 20, y,
                        f"Similarity: {match['similarity']:.1%}")
            y -= 15
            c.drawString(self.margin + 20, y,
                        f"Structure: {match['target_shape']} vs {match['ref_shape']}")
            y -= 25


# ============================================================================
# MAIN EXECUTION
# ============================================================================

def main():
    """Main execution function."""
    print("\n" + "=" * 70)
    print("  ADVANCED PDF PLAGIARISM DETECTION TOOL")
    print("=" * 70)
    print("\n Features:")
    print("  â€¢ Multi-layer detection (n-gram + semantic)")
    print("  â€¢ Vector database for large-scale comparison")
    print("  â€¢ Multiple occurrence tracking")
    print("  â€¢ Turnitin-style clean report + detailed analysis")
    print("  â€¢ Automatic references section filtering")
    print("=" * 70)
    
    # ========================================================================
    # PARSE COMMAND LINE ARGUMENTS
    # ========================================================================
    
    if len(sys.argv) < 3:
        print("\n ERROR: Insufficient arguments")
        print("\n Usage:")
        print("  python semantic_check.py target.pdf reference1.pdf [reference2.pdf ...]")
        print("\nExample:")
        print("  python semantic_check.py student_paper.pdf source1.pdf source2.pdf source3.pdf")
        sys.exit(1)
    
    target_pdf = sys.argv[1]
    reference_pdfs = sys.argv[2:]
    
    # ========================================================================
    # VALIDATION
    # ========================================================================
    
    print(f"\n Configuration:")
    print(f"  Target document: {os.path.basename(target_pdf)}")
    print(f"  Reference documents: {len(reference_pdfs)}")
    
    if not os.path.exists(target_pdf):
        print(f"\n ERROR: Target PDF not found: {target_pdf}")
        sys.exit(1)
    
    valid_references = []
    for ref_pdf in reference_pdfs:
        if os.path.exists(ref_pdf):
            valid_references.append(ref_pdf)
            print(f"     {os.path.basename(ref_pdf)}")
        else:
            print(f"      WARNING: Reference PDF not found (skipping): {ref_pdf}")
    
    if not valid_references:
        print("\n ERROR: No valid reference PDFs found!")
        sys.exit(1)
    
    # ========================================================================
    # OUTPUT FILES
    # ========================================================================
    
    output_dir = os.path.dirname(target_pdf) or "."
    output_turnitin = os.path.join(output_dir, "plagiarism_report_turnitin.pdf")
    output_detailed = os.path.join(output_dir, "plagiarism_report_detailed.pdf")
    output_json = os.path.join(output_dir, "plagiarism_report_data.json")
    
    print(f"\n Output directory: {output_dir}")
    
    # ========================================================================
    # INITIALIZE DETECTOR
    # ========================================================================
    
    print("\n" + "=" * 70)
    print("  INITIALIZING PLAGIARISM DETECTOR")
    print("=" * 70)
    
    try:
        detector = AdvancedPlagiarismDetector()
    except Exception as e:
        print(f"\n ERROR: Failed to initialize detector: {e}")
        sys.exit(1)
    
    # ========================================================================
    # LOAD REFERENCE DOCUMENTS
    # ========================================================================
    
    try:
        detector.load_reference_documents(valid_references)
    except Exception as e:
        print(f"\n ERROR: Failed to load reference documents: {e}")
        import traceback
        traceback.print_exc()
        sys.exit(1)
    
    # ========================================================================
    # ANALYZE TARGET DOCUMENT
    # ========================================================================
    
    try:
        results = detector.analyze_target_document(target_pdf)
    except Exception as e:
        print(f"\n ERROR: Failed to analyze target document: {e}")
        import traceback
        traceback.print_exc()
        sys.exit(1)
    
    # ========================================================================
    # GENERATE TURNITIN-STYLE PDF REPORT
    # ========================================================================
    
    print("\n" + "=" * 70)
    print(" GENERATING TURNITIN-STYLE PDF REPORT")
    print("=" * 70)
    
    try:
        turnitin_report = TurnitinStyleReport()
        turnitin_report.create_report(results, output_turnitin, target_pdf)
    except Exception as e:
        print(f"\n  WARNING: Failed to generate Turnitin-style report: {e}")
        import traceback
        traceback.print_exc()
    
    # ========================================================================
    # GENERATE DETAILED PDF REPORT
    # ========================================================================
    
    print("\n" + "=" * 70)
    print(" GENERATING DETAILED ANALYSIS REPORT")
    print("=" * 70)
    
    try:
        detailed_report = DetailedPDFReport()
        detailed_report.create_report(results, output_detailed)
    except Exception as e:
        print(f"\n  WARNING: Failed to generate detailed report: {e}")
        import traceback
        traceback.print_exc()
    
    # ========================================================================
    # SAVE JSON DATA
    # ========================================================================
    
    print("\nSaving analysis data to JSON...")
    try:
        # Calculate statistics
        severity_counts = {'high': 0, 'medium': 0, 'low': 0}
        for matches in results['matches'].values():
            for match in matches:
                severity_counts[match.match_type] += 1
        
        json_data = {
            'summary': {
                'target_sentences_count': len(results['target_sentences']),
                'sentences_flagged': len(results['matches']),
                'total_text_matches': sum(len(matches) for matches in results['matches'].values()),
                'image_matches': len(results.get('image_matches', [])),
                'table_matches': len(results.get('table_matches', [])),
                'severity_breakdown': severity_counts
            },
            'text_matches': {
                str(idx): [match.to_dict() for match in matches]
                for idx, matches in results['matches'].items()
            },
            'image_matches': [
                {
                    'target_page': m['target_page'],
                    'ref_page': m['ref_page'],
                    'ref_name': m['ref_name'],
                    'similarity': m['similarity']
                }
                for m in results.get('image_matches', [])
            ],
            'table_matches': [
                {
                    'target_page': m['target_page'],
                    'ref_page': m['ref_page'],
                    'ref_name': m['ref_name'],
                    'similarity': m['similarity'],
                    'target_shape': m['target_shape'],
                    'ref_shape': m['ref_shape']
                }
                for m in results.get('table_matches', [])
            ]
        }
        
        with open(output_json, 'w', encoding='utf-8') as f:
            json.dump(json_data, f, indent=2, ensure_ascii=False)
        
        print(f"Analysis data saved to: {output_json}")
    except Exception as e:
        print(f"\n WARNING: Failed to save JSON data: {e}")
    
    # ========================================================================
    # FINAL SUMMARY
    # ========================================================================
    
    print("\n" + "=" * 70)
    print("ANALYSIS COMPLETE")
    print("=" * 70)
    
    sentences_flagged = len(results['matches'])
    total_sentences = len(results['target_sentences'])
    total_matches = sum(len(matches) for matches in results['matches'].values())
    image_matches_count = len(results.get('image_matches', []))
    table_matches_count = len(results.get('table_matches', []))
    
    print(f"\nResults Summary:")
    print(f"   â€¢ Total sentences analyzed: {total_sentences}")
    print(f"   â€¢ Sentences flagged: {sentences_flagged}")
    print(f"   â€¢ Total text matches found: {total_matches}")
    print(f"   â€¢ Image matches found: {image_matches_count}")
    print(f"   â€¢ Table matches found: {table_matches_count}")
    
    if total_sentences > 0:
        percentage = (sentences_flagged / total_sentences) * 100
        print(f"   â€¢ Text similarity percentage: {percentage:.2f}%")
    
    print(f"\nOutput files:")
    if os.path.exists(output_turnitin):
        print(f"   Turnitin-style Report: {output_turnitin}")
    if os.path.exists(output_detailed):
        print(f"   Detailed Analysis: {output_detailed}")
    if os.path.exists(output_json):
        print(f"   JSON Data: {output_json}")
    
    print("\n" + "=" * 70)
    print("Thank you for using the Advanced Plagiarism Detection Tool!")
    print("=" * 70 + "\n")


if __name__ == "__main__":
    main()