# ConnectSphere — ERD (Crow's Foot, Mermaid)

Paste into https://mermaid.live or draw.io (Insert → Advanced → Mermaid) to export a PNG for the report.

```mermaid
erDiagram
    USERS ||--o{ FRIENDSHIPS : "sends (requester)"
    USERS ||--o{ FRIENDSHIPS : "receives (addressee)"
    USERS ||--o{ POSTS : "authors (0..N)"
    USERS ||--o{ COMMENTS : "writes (0..N)"
    USERS ||--o{ REACTIONS : "gives (0..N)"
    USERS ||--o{ INTEREST_GROUPS : "creates (0..N)"
    USERS ||--o{ GROUP_MEMBERS : "joins (0..N)"
    INTEREST_GROUPS ||--o{ GROUP_MEMBERS : "has (0..N)"
    INTEREST_GROUPS |o--o{ POSTS : "contains (0..N, optional)"
    POSTS ||--o{ COMMENTS : "receives (0..N)"
    POSTS ||--o{ REACTIONS : "has (0..N)"

    USERS {
      int user_id PK
      varchar email UK
      varchar username UK
      varchar password_hash
      varchar bio
      varchar profile_photo
      datetime join_date
    }
    FRIENDSHIPS {
      int friendship_id PK
      int requester_id FK
      int addressee_id FK
      enum status
      datetime created_at
      datetime responded_at
      int user_low_id "generated LEAST"
      int user_high_id "generated GREATEST"
    }
    INTEREST_GROUPS {
      int group_id PK
      varchar group_name UK
      varchar description
      tinyint is_private
      int creator_id FK
      datetime created_at
    }
    GROUP_MEMBERS {
      int group_id PK,FK
      int user_id PK,FK
      enum role
      datetime joined_at
    }
    POSTS {
      int post_id PK
      int user_id FK
      int group_id FK "nullable"
      text content
      varchar image_path
      enum visibility
      datetime created_at
    }
    COMMENTS {
      int comment_id PK
      int post_id FK
      int user_id FK
      varchar content
      datetime created_at
    }
    REACTIONS {
      int reaction_id PK
      int post_id FK
      int user_id FK
      enum reaction_type
      datetime created_at
    }