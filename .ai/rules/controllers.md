---
paths:
  - 'app/Http/Controllers/**'
---

# Controllers

## Thin final controllers that delegate to a service or an action
Controllers are `final`, inject their service or action as a `private readonly` promoted constructor property, and each action only authorizes, calls one service method or one action and returns a JSON:API resource (or `response()->noContent()` when there's nothing to return, never a `{"message": …}` body). A resource controller calls its service (list, create, update, delete); a controller for a specific operation (moderation, login) calls an Action. No queries or business rules in controllers.

## Model non-CRUD actions as their own resource controller
Controllers only use resource method names (`index`, `show`, `store`, `update`, `destroy`). Give a non-CRUD action its own noun-named controller instead of a custom method, e.g. moderating an author is `AuthorModerationController@update` on `Route::apiSingleton('authors.moderation', …)`, and login/logout is `AccessTokenController@store`/`destroy`.

## Controller PHPDoc is the API documentation
Give every controller action a PHPDoc whose first line is a few-word summary (`Create an author.`) and whose next paragraph states what the client must know (who may call it, what is refused). Scramble publishes them at `/docs/api`, so write them for API consumers. A `store` action that creates a resource puts `/** @status 201 */` on its `return`, because Scramble can't tell that the resource answers `201 Created`. Responses Scramble can't infer (JSON:API errors, `429`, `400` from Query Builder) are added by the transformers in `AppServiceProvider::configureApiDocs()`. A response Scramble infers but the action never answers (a `@throws` the request can't reach, the `422` of a Form Request without rules, the `403` of an ability that always allows) is removed with `#[IgnoreResponse(<status>)]` on the action.

## Authorize in the Form Request, else Gate::authorize() in the action
Authorization goes through Policies. When the action has a Form Request, check the policy in its `authorize()`; otherwise call `Gate::authorize('<ability>', $model)` first thing in the controller action. Never use `can:` middleware. If the ability returns a `Response` (e.g. `denyAsNotFound()`), return `Gate::inspect(…)` from `authorize()` so the 404 isn't flattened to a 403.
