# OpenEMR Chart Summary Module - Comprehensive Review

## Module Overview
**Name:** oe-module-chart-summary (Patient Chart Summary)  
**Version:** 1.0.0  
**Purpose:** Integrates OpenEMR with OpenAI to generate AI-powered patient chart summaries  
**Author:** Pedro P. Camellon <pedropcamellon@gmail.com>  
**License:** GNU General Public License 3

---

## Module Structure

```
oe-module-chart-summary/
├── src/
│   ├── Bootstrap.php                    # Module initialization & event hooks
│   ├── Routes.php                        # URL routing utilities
│   ├── Setup.php                         # Setup functionality
│   ├── Controllers/
│   │   ├── HomeController.php            # Home page controller
│   │   ├── ConfigController.php          # Configuration management
│   │   ├── SummaryActionController.php   # Summary request handling
│   │   ├── TemplateController.php        # Template rendering
│   │   └── FormsDiscoveryAndSelector.php # Form discovery
│   ├── Services/
│   │   ├── ConfigService.php             # Configuration persistence
│   │   ├── OpenAIService.php             # OpenAI API integration
│   │   ├── PatientDataService.php        # Patient data extraction
│   │   ├── SummaryService.php            # Summary orchestration
│   │   ├── FormConfigService.php         # Form configuration
│   │   ├── FormDiscoveryService.php      # Form discovery
│   │   └── [Other service files]
│   └── Models/
│       └── ModuleSchema.php              # Database schema definitions
├── templates/
│   ├── base.html.twig                    # Base Twig template
│   ├── summary-widget.html.twig          # Patient summary widget
│   ├── config.html.twig                  # Configuration page
│   └── [Other templates]
├── public/
│   ├── index.php                         # Public entry point (router)
│   ├── test-patient-data.php             # Testing utility
│   └── assets/
│       ├── js/
│       │   ├── summary-widget.js         # Widget JavaScript
│       │   └── chart-summary.js          # General JS utilities
│       └── css/
│           ├── chart-summary.css         # Summary and widget styles
│           ├── config.css                # Configuration page styles
│           ├── loading-spinner.css       # Loading indicator
│           └── theme.css                 # Shared colors
├── tests/
│   ├── mocks/                            # Mock classes for testing
│   ├── manual/                           # Manual test scripts
│   └── [Unit test files]
├── acl/
│   ├── acl_setup.php                     # ACL permission setup
│   └── acl_remove.php                    # ACL cleanup
├── moduleConfig.php                      # Module configuration entry point
├── install.php                           # Installation script
├── openemr.bootstrap.php                 # Bootstrap loader
├── table.sql                             # Database schema
├── composer.json                         # PHP dependencies
├── README.md                             # User documentation
└── version.php                           # Version information
```

---

## Key Features

### 1. **AI-Powered Patient Summaries**
- Integrates with OpenAI API (GPT-4, GPT-4-Turbo, GPT-3.5-Turbo)
- Generates summaries from comprehensive patient data
- Caches summaries for performance optimization

### 2. **Patient Data Extraction**
- Demographics extraction
- Problems/conditions
- Medications
- Allergies
- Vitals
- Encounters
- Lab results
- Immunizations
- Procedures
- Social history
- Configurable form data inclusion

### 3. **Specialty-Based Summaries**
- Detects provider specialty from patient's assigned provider
- Tailors summary format based on medical specialty
- Default fallback to "General" if specialty unavailable

### 4. **Configurable Timeframes**
- Last 3 months
- Last 6 months (default)
- Last 1 year
- Last 2 years
- All available data

### 5. **Security Features**
- CSRF protection on all form submissions and API calls
- Secure OpenAI API key storage in database
- Input validation and sanitization
- Comprehensive error handling
- No patient PHI in logs

### 6. **Performance Features**
- Two-layer caching system (file-based & database)
- Configurable cache TTL (default: 3600 seconds)
- Force refresh capability for on-demand updates

### 7. **User Interface**
- Widget embedded in patient dashboard
- Configuration management page
- Form discovery and selection interface
- Responsive Bootstrap-based design

---

## Database Schema

### Tables Created

#### 1. `module_chart_summary_config`
Stores AI provider configuration settings:
- `openai_api_key`: Encrypted API key
- `openai_model`: Free-text model name, required when OpenAI is selected
- `cache_ttl`: Cache duration in seconds
- `verify_ssl`: SSL verification flag
- `last_updated`: Timestamp

#### 2. `module_chart_summary_summaries`
Caches generated summaries:
- `id`: Primary key
- `uuid`: Unique identifier for summary
- `pid`: Patient ID
- `patient_uuid`: Patient UUID
- `summary_text`: Generated summary
- `generated_date`: Creation timestamp
- `expires_date`: Cache expiration

#### 3. `module_chart_summary_form_config`
Stores form configuration:
- Form names and titles
- Associated database tables
- Active status
- JSON field mappings
- Business rules configuration

#### 4. `module_chart_summary_form_fields`
Defines individual form fields:
- Field identifiers and names
- Data types
- Required flags
- Summary inclusion rules
- Clinical significance levels
- Priority for inclusion

#### 5. `module_chart_summary_selected_forms`
Tracks selected forms for summarization:
- Form type (LBF or registered)
- Form identifier
- Display name
- Active status

#### 6. `module_chart_summary_forms_config`
General forms configuration options:
- Option-value key-value storage

---

## Event Hooks & Integration Points

### Event Listeners (Bootstrap.php)

1. **PatientDemographicsRenderEvent::EVENT_SECTION_LIST_RENDER_AFTER**
   - Adds patient summary widget to patient dashboard
   - Called when patient demographics section renders

2. **PatientDemographicsRenderEvent::EVENT_RENDER_POST_PAGELOAD**
   - Injects CSS and JavaScript assets
   - Sets up JavaScript configuration with CSRF tokens and URLs

3. **MenuEvent::MENU_UPDATE**
   - Adds "Data Forms Selector" menu item to module admin menu

### Router Actions (public/index.php)

| Action | Method | Purpose |
|--------|--------|---------|
| `home` | GET | Render home page |
| `config` | GET | Configuration page |
| `save-config` | POST | Save configuration settings |
| `test-connection` | POST | Test OpenAI connection |
| `get-summary` | GET | Retrieve existing summary |
| `generate-summary` | POST | Generate new summary |
| `widget` | GET | Render summary widget |
| `forms-config` | GET | Form discovery page |
| `get-lbf-forms` | GET | Get LBF forms list |
| `get-registered-forms` | GET | Get registered forms list |
| `save-forms-config` | POST | Save form selections |

---

## Service Layer Architecture

### ConfigService
**Responsibilities:**
- Load/save OpenAI configuration
- Validate model selections
- Manage cache TTL settings
- API key masking for display

**Key Methods:**
- `getConfig()`: Retrieve all settings
- `saveConfig(array)`: Save settings
- `getConfigValue(string, mixed)`: Get single setting
- `maskApiKey(string)`: Mask API keys for UI display
- OpenAI model name validation: require a non-empty name of at most 64 characters

### PatientDataService
**Responsibilities:**
- Extract comprehensive patient data
- Manage data caching
- Support form-based data configuration
- Handle multiple data types

**Key Methods:**
- `getPatientData(int, bool)`: Get all patient data (cached)
- `fetchPatientData(int)`: Fetch fresh data from database
- Individual methods for each data type (demographics, problems, medications, etc.)
- `loadSelectedForms()`: Load configured forms for data extraction

### OpenAIService
**Responsibilities:**
- Communicate with OpenAI API
- Generate patient summaries
- Handle API errors and rate limiting
- Test API connectivity

**Key Methods:**
- `generatePatientSummary(array, string, string)`: Generate summary
- `testConnection()`: Verify API connectivity
- Format patient data for AI processing

### SummaryService
**Responsibilities:**
- Orchestrate summary generation workflow
- Manage summary caching (file & database)
- Retrieve or generate summaries
- Persist summaries to database

**Key Methods:**
- `getPatientSummary(int)`: Retrieve a stored summary
- `generateSummary(SummaryGenerationRequest)`: Fetch patient data and generate a summary
- `getSummary(int)`: Retrieve existing summary
- `saveSummary(int, string, string)`: Save to database
- `getProviderSpecialty(int)`: Get patient's provider specialty

---

## Controllers

### ConfigController
Manages configuration CRUD operations:
- Render configuration form
- Save configuration
- Test API connections

### SummaryActionController and SummaryService
The action controller validates and dispatches summary requests. The service fetches patient chart data, generates summaries, and retrieves or deletes stored summaries.

### TemplateController
Renders Twig templates:
- Summary widget rendering
- Form configuration UI
- Configuration pages

### HomeController
Renders module home page

### FormsDiscoveryAndSelector
Discovers and manages form selection:
- List available LBF forms
- List registered forms
- Save form selections

---

## Configuration Flow

### Installation Steps
1. Extract module to `/interface/modules/custom_modules/oe-module-chart-summary/`
2. Run `composer install` to install dependencies
3. Database tables created via module manager
4. Access module configuration through Administration > Modules

### Configuration Parameters
- **OpenAI API Key**: Required, stored securely in database
- **OpenAI Model**: Free-text provider model name, required when OpenAI is selected
- **Cache TTL**: Duration to cache summaries (default 3600 seconds)
- **Verify SSL**: Enable/disable SSL certificate verification

---

## Security Considerations

### Implemented Security Measures

1. **CSRF Protection**
   - All form submissions protected with CSRF tokens
   - Tokens validated via `CsrfUtils::verifyCsrfToken()`
   - Tokens embedded in JavaScript configuration

2. **Authentication & Authorization**
   - ACL checks for admin-only operations
   - Patient access restrictions (not explicitly shown but assumed)

3. **Data Protection**
   - API keys stored in database (not in config files)
   - No patient PHI logged in error messages
   - Input validation and sanitization

4. **Error Handling**
   - Comprehensive try-catch blocks
   - Logging errors without exposing sensitive data
   - User-friendly error messages

### Potential Security Enhancements

- Consider adding database encryption for API keys at rest
- Implement API rate limiting
- Add audit logging for summary generation
- Consider PII masking in debugging output

---

## Performance Considerations

### Caching Strategy

**Two-Layer Caching:**
1. **File-based Cache (Symfony FilesystemAdapter)**
   - Location: `{OE_SITE_DIR}/documents/cache/`
   - Used for patient data and summaries
   - Configurable TTL per setting

2. **Database Cache**
   - Summaries stored in `module_chart_summary_summaries`
   - Allows fallback if file cache unavailable
   - Tracks generation and expiration dates

### Performance Features
- Configurable cache duration (60-86400 seconds)
- Force refresh capability for testing
- Async summary generation via AJAX
- Efficient database queries with proper indexing

---

## Dependencies

### Composer Dependencies
```json
{
  "guzzlehttp/guzzle": "^7.0",      // HTTP client for API calls
  "symfony/cache": "^5.0"            // Caching framework
}
```

### Development Dependencies
```json
{
  "phpunit/phpunit": "^9.5"         // Unit testing
}
```

### OpenEMR Dependencies
- Core OpenEMR framework
- Twig templating engine
- Symfony EventDispatcher
- OpenEMR database utilities (sqlStatement, sqlQuery, etc.)

---

## Compliance & Standards

### Code Standards
- **PSR-4**: Namespace and autoloading
- **OpenEMR Standards**: 
  - Uses `$GLOBALS['webroot']` for path references
  - Uses `$_SESSION['site_id']` for multi-site support
  - Follows OpenEMR ACL patterns
  - Uses OpenEMR database functions

### Twig Templates
- No PHP code in Twig templates (compliant)
- Text escaping and translation: `{{ 'Text' | xlt }}`
- Header setup: `{{ setupHeader() }}`
- Asset path references via `$GLOBALS['webroot']`

---

## Testing Infrastructure

### Test Files
- `tests/bootstrap.php`: Test environment setup
- `tests/SummaryServiceTest.php`: Summary service unit tests
- `tests/PatientDataServiceTest.php`: Patient data service tests
- `tests/ConfigControllerTest.php`: Configuration controller tests
- `tests/ConfigServiceTest.php`: Configuration service tests
- `tests/IntegrationTest.php`: End-to-end integration tests

### Mock Objects
- Available mocks in `tests/mocks/` directory
- Supports testing without full OpenEMR environment

### Test Utilities
- `tests/manual/test_patient_data.php`: Manual patient data testing
- `tests/manual/test_encounters_function.php`: Encounter function testing
- `public/test-patient-data.php`: Browser-accessible test page

### Running Tests
```bash
./run-tests.sh        # Runs all tests
# or
phpunit              # Direct PHPUnit execution
```

---

## Known Limitations & Considerations

### Current Implementation
1. **Specialty Detection**: Requires patient to have assigned provider with specialty field
2. **Form Selection**: Requires manual configuration of forms to include in summaries
3. **Timeframe Handling**: Currently passed to AI but not filtered at database level
4. **Caching**: File-based cache path depends on `$OE_SITE_DIR` variable

### Areas for Enhancement
1. **Advanced Filtering**: Database-level filtering by date range
2. **Background Processing**: Could offload long-running summaries to background service
3. **API Flexibility**: Currently hardcoded to OpenAI (could be abstracted for other providers)
4. **Performance**: Could implement asynchronous summary generation
5. **Webhooks**: Could support webhook callbacks for summary completion

---

## Module Entry Points

### Public URLs
```
/interface/modules/custom_modules/oe-module-chart-summary/public/index.php?action=home
/interface/modules/custom_modules/oe-module-chart-summary/public/index.php?action=config
/interface/modules/custom_modules/oe-module-chart-summary/public/index.php?action=widget&pid={pid}
```

### Configuration Entry Point
```
/interface/modules/custom_modules/oe-module-chart-summary/moduleConfig.php
```

### Installation Entry Point
```
/interface/modules/custom_modules/oe-module-chart-summary/install.php
```

---

## Development Guide

### Adding New Features

1. **New Data Type Extraction**
   - Add method to `PatientDataService::fetchPatientData()`
   - Add corresponding retrieval method
   - Update `$patientData` array structure

2. **New Configuration Options**
   - Add column to `module_chart_summary_config` table
   - Update `ConfigService::getConfig()` method
   - Update configuration template

3. **New Routes/Actions**
   - Add case to switch statement in `public/index.php`
   - Create corresponding controller method
   - Add CSRF protection if needed

### Code Organization
- **Services**: Business logic
- **Controllers**: Request handling
- **Models**: Data structures
- **Templates**: UI rendering
- **Tests**: Unit & integration tests

---

## Documentation Files
- `README.md`: User-facing documentation
- `MODULE_REVIEW.md`: This comprehensive review
- Inline code comments for complex logic

---

## Quick Reference

### Environment Variables Used
- `$GLOBALS['webroot']`: OpenEMR web root path
- `$GLOBALS['OE_SITE_DIR']`: Current site directory
- `$_SESSION['site_id']`: Current site identifier
- `$GLOBALS['kernel']`: OpenEMR kernel instance

### Database Functions Used
- `sqlStatement()`: Execute parameterized query (returns resource)
- `sqlQuery()`: Execute query, return single row
- `sqlFetchArray()`: Fetch row from result
- `escape_table_name()`: Escape table names
- `escape_sql_column_name()`: Escape column names

### Translation Function
- `xlt()`: Translate text for display
- `xl()`: Legacy translation function
- `xla()`: Translate attribute values

---

## Summary

The **oe-module-chart-summary** module is a well-structured, security-conscious implementation that integrates OpenAI with OpenEMR to provide intelligent patient summary generation. It follows OpenEMR conventions, implements proper caching strategies, and maintains separation of concerns through a service-oriented architecture.

**Strengths:**
✓ Clean architecture with separated concerns  
✓ Comprehensive data extraction capabilities  
✓ Two-layer caching strategy  
✓ Security-first design (CSRF, input validation)  
✓ Extensive error handling and logging  
✓ Flexible configuration system  
✓ Testing infrastructure  

**Areas for Consideration:**
- Document background service integration options
- Consider database-level filtering for timeframes
- Evaluate performance with large patient datasets
- Plan for API alternative providers

---

**Module Ready for Production Development Tasks**
